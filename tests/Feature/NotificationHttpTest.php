<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class NotificationHttpTest extends ReadingPlanHttpTestCase
{
    #[DataProvider('guestRouteProvider')]
    public function test_通知の両ルートは未認証を拒否する(string $method, string $name): void
    {
        $notice = $this->sendReminder(User::factory()->create());
        $before = $this->snapshot();
        $url = route($name, $name === 'notifications.read' ? ['id' => $notice->id] : []);

        $this->{$method}($url)->assertRedirect(route('login'));
        $this->assertSame($before, $this->snapshot());
    }

    public static function guestRouteProvider(): array
    {
        return [['get', 'notifications.index'], ['post', 'notifications.read']];
    }

    public function test_本人に通知がなければ空表示となり他人の通知を混入しない(): void
    {
        $other = $this->sendReminder(User::factory()->create());
        $this->actingAs(User::factory()->create(), 'web')->get(route('notifications.index'))
            ->assertOk()->assertViewHas('notifications', fn ($items): bool => $items->isEmpty())
            ->assertSeeText('通知はありません。')->assertDontSeeText($other->data['book_title']);
    }

    public function test_本人の既読未読を発行日時と_idの降順で表示し_getで既読化しない(): void
    {
        $user = User::factory()->create();
        $low = $this->sendReminder($user, '00000000-0000-4000-8000-000000000001');
        $high = $this->sendReminder($user, '00000000-0000-4000-8000-000000000002');
        $old = $this->sendReminder($user, '00000000-0000-4000-8000-000000000003');
        $old->forceFill(['created_at' => '2026-12-02 12:00:00', 'read_at' => '2026-12-02 13:00:00'])->save();
        $foreign = $this->sendReminder(User::factory()->create());
        $before = $this->snapshot();

        $response = $this->actingAs($user, 'web')->get(route('notifications.index'))
            ->assertOk()->assertViewIs('notifications.index')
            ->assertViewHas('notifications', fn ($items): bool => $items->modelKeys() === [$high->id, $low->id, $old->id])
            ->assertSeeText($old->data['book_title'])->assertDontSeeText($foreign->data['book_title']);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(2, $user->unreadNotifications()->count());
        $this->assertSame(2, substr_count($response->getContent(), '既読にする'));
    }

    public function test_本人の対象だけを既読化し偽造入力を無視し再要求でも最初の日時を維持する(): void
    {
        $user = User::factory()->create();
        $notice = $this->sendReminder($user);
        $other = $this->sendReminder($user);
        $before = $notice->getRawOriginal();
        $otherBefore = $other->getRawOriginal();
        $this->actingAs($user, 'web')->post(route('notifications.read', $notice->id), [
            'read_at' => '2000-01-01 00:00:00', 'data' => ['title' => '改変'],
            'notifiable_id' => 999, 'notifiable_type' => Book::class,
        ])->assertRedirect(route('notifications.index'))->assertSessionHas('success', '通知を既読にしました。');

        $expected = array_replace($before, ['read_at' => '2026-12-03 12:34:56', 'updated_at' => '2026-12-03 12:34:56']);
        $this->assertSame($expected, $notice->fresh()->getRawOriginal());
        $this->assertSame($otherBefore, $other->fresh()->getRawOriginal());
        $this->assertSame(1, $user->unreadNotifications()->count());
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 13, 35, 0, 'UTC'));
        $this->post(route('notifications.read', $notice->id))
            ->assertRedirect(route('notifications.index'))->assertSessionHas('success', '通知を既読にしました。');
        $this->assertSame($expected, $notice->fresh()->getRawOriginal());
        $this->get(route('notifications.index'))->assertOk()->assertSeeText('通知を既読にしました。');
    }

    #[DataProvider('foreignNotificationProvider')]
    public function test_他人または異なる_morph_typeの既読化は_403で拒否する(bool $otherType): void
    {
        $user = User::factory()->create();
        $notice = $this->sendReminder($otherType ? $user : User::factory()->create());
        if ($otherType) {
            $notice->forceFill(['notifiable_type' => Book::class])->save();
        }
        $before = $this->snapshot();

        $this->actingAs($user, 'web')->post(route('notifications.read', $notice->id))
            ->assertForbidden()->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    public static function foreignNotificationProvider(): array
    {
        return [['otherType' => false], ['otherType' => true]];
    }

    public function test_存在しない通知は_404となる(): void
    {
        $before = $this->snapshot();
        $this->actingAs(User::factory()->create(), 'web')
            ->post(route('notifications.read', '00000000-0000-4000-8000-000000000000'))
            ->assertNotFound()->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('deletionProvider')]
    public function test_実通知は計画や書籍の削除後も保存済み_dataだけで表示し既読化できる(bool $deleteBook): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);
        $plan->book->update(['title' => '<script>alert(1)</script>発行時の書名']);
        $notice = $this->sendReminder($user, plan: $plan);
        $data = $notice->data;
        $deleteBook ? $plan->book->delete() : $plan->delete();
        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);

        $this->actingAs($user, 'web')->get(route('notifications.index'))->assertOk()
            ->assertSee($data['book_title'])->assertSee($data['body'])
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->post(route('notifications.read', $notice->id))->assertRedirect(route('notifications.index'));
        $this->assertSame($data, $notice->fresh()->data);
        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public static function deletionProvider(): array
    {
        return [[false], [true]];
    }

    public function test_既存画面の_pcとモバイルの未読件数は本人分と一致し照会を二重化しない(): void
    {
        $user = User::factory()->create();
        $this->sendReminder($user);
        $this->sendReminder($user);
        $read = $this->sendReminder($user);
        $read->markAsRead();
        $this->sendReminder(User::factory()->create());
        $book = Book::factory()->for($user)->create();
        $this->actingAs($user, 'web');

        foreach ([route('books.index'), route('books.show', $book), route('reading-plans.index'), route('reports.index')] as $url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $response = $this->get($url)->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $document = new DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath = new DOMXPath($document);
            $badges = $xpath->query('//nav//a[@href="'.route('notifications.index').'"]/span');
            $this->assertSame(2, $badges->length);
            foreach ($badges as $badge) {
                $this->assertSame('2', trim($badge->textContent));
            }
            $this->assertCount(1, array_filter($queries, fn (array $query): bool => str_contains($query['query'], 'from `notifications`') && str_contains($query['query'], 'count(*)')));
        }
    }

    public function test_既読化の保存後障害は更新と成功表示を残さない(): void
    {
        $user = User::factory()->create();
        $notice = $this->sendReminder($user);
        $before = $this->snapshot();
        $connection = DB::connection();
        $original = $connection->getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $injected = false;
        $dispatcher->listen(QueryExecuted::class, function (QueryExecuted $event) use (&$injected): void {
            if (! $injected && str_starts_with(strtolower(str_replace('`', '', $event->sql)), 'update notifications ')) {
                $injected = true;
                throw new RuntimeException('issue93-read-rollback');
            }
        });
        $connection->setEventDispatcher($dispatcher);
        try {
            $this->actingAs($user, 'web')->post(route('notifications.read', $notice->id))
                ->assertStatus(500)->assertHeaderMissing('Location')->assertSessionMissing('success');
        } finally {
            $connection->setEventDispatcher($original);
        }
        $this->assertTrue($injected);
        $this->assertSame($before, $this->snapshot());
    }

    private function sendReminder(User $user, ?string $id = null, ?ReadingPlan $plan = null): DatabaseNotification
    {
        if ($plan === null) {
            $plan = $this->createPlan($user);
            $plan->book->update(['title' => '通知書籍'.$plan->id]);
        }
        $reminder = new ReadingPlanReminder($plan->id, $plan->book_id, $plan->book->title, '2026-12-10', 'on_due_date');
        $reminder->id = $id ?? (string) Str::uuid();
        Notification::send($user, $reminder);

        return $user->notifications()->findOrFail($reminder->id);
    }
}
