<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadingPlanCsrfTest extends ReadingPlanHttpTestCase
{
    private const TOKEN = 'expected-reading-plan-csrf-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(VerifyCsrfToken::class, EnforcedReadingPlanCsrfMiddleware::class);
        $this->withHeaders(['X-CSRF-TOKEN' => '', 'X-XSRF-TOKEN' => '']);
        $this->app['session']->forget('success');
    }

    #[DataProvider('有効トークンの操作')]
    public function test_有効トークンで読書計画と通知を操作できる(string $operation): void
    {
        [$user, $book, $plan, $notice, $payload] = $this->操作の準備($operation);
        $before = $this->snapshot();
        $payload['_token'] = self::TOKEN;
        $this->actingAs($user, 'web')->withSession(['_token' => self::TOKEN]);

        $response = $this->操作を送信($operation, $plan, $notice, $payload);
        $message = match ($operation) {
            'store' => '読書計画を登録しました。',
            'update' => '読書計画を更新しました。',
            'complete' => '読書計画を完了しました。',
            'destroy' => '読書計画を削除しました。',
            'read' => '通知を既読にしました。',
        };
        $response->assertRedirect(route($operation === 'read' ? 'notifications.index' : 'reading-plans.index'))
            ->assertSessionHasNoErrors()->assertSessionHas('success', $message);
        $this->assertAuthenticatedAs($user, 'web');

        $expected = $before;
        $now = '2026-12-03 12:34:56';
        if ($operation === 'store') {
            $saved = ReadingPlan::query()->where('user_id', $user->id)->where('book_id', $book->id)->sole();
            $row = (array) DB::table('reading_plans')->find($saved->id);
            $this->assertSame([
                'id' => $saved->id, 'user_id' => $user->id, 'book_id' => $book->id,
                'target_date' => $payload['target_date'], 'status' => 'in_progress',
                'completed_at' => null, 'expired_at' => null,
                'created_at' => $now, 'updated_at' => $now, 'active_slot' => 1,
            ], $row);
            $this->assertGreaterThan(max(array_column($before['reading_plans'], 'id')), $saved->id);
            $expected['reading_plans'][] = $row;
        } elseif ($operation === 'destroy') {
            $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
            $expected['reading_plans'] = array_values(array_filter($before['reading_plans'],
                fn (array $row): bool => $row['id'] !== $plan->id));
        } elseif ($operation === 'read') {
            $expected['notifications'] = array_map(fn (array $row): array => $row['id'] === $notice->id
                ? array_replace($row, ['read_at' => $now, 'updated_at' => $now]) : $row,
                $before['notifications']);
        } else {
            $changes = $operation === 'update'
                ? ['target_date' => $payload['target_date'], 'updated_at' => $now]
                : ['status' => 'completed', 'completed_at' => $now, 'active_slot' => null, 'updated_at' => $now];
            $expected['reading_plans'] = array_map(fn (array $row): array => $row['id'] === $plan->id
                ? array_replace($row, $changes) : $row, $before['reading_plans']);
        }
        $this->assertSame($expected, $this->snapshot());
    }

    public static function 有効トークンの操作(): array
    {
        return [
            '登録' => ['store'],
            '期日更新' => ['update'],
            '読了' => ['complete'],
            '削除' => ['destroy'],
            '通知既読化' => ['read'],
        ];
    }

    #[DataProvider('トークン不備の操作')]
    public function test_トークン不備では認証と計画通知の保存値を保持する(string $operation, ?string $submittedToken): void
    {
        [$user, $book, $plan, $notice, $payload] = $this->操作の準備($operation);
        $before = $this->snapshot();
        if ($submittedToken !== null) {
            $payload['_token'] = $submittedToken;
        }
        $this->actingAs($user, 'web')->withSession(['_token' => self::TOKEN, 'csrf_probe' => 'preserved']);

        // 419は採用品質設計であり、H054の具体的な応答指定とは区別する。
        $this->操作を送信($operation, $plan, $notice, $payload)->assertStatus(419)
            ->assertSessionMissing('success')->assertSessionHas('csrf_probe', 'preserved');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame($before, $this->snapshot());
    }

    public static function トークン不備の操作(): array
    {
        $cases = [];
        foreach (self::有効トークンの操作() as $label => [$operation]) {
            $cases[$label.'で欠落'] = [$operation, null];
            $cases[$label.'で不一致'] = [$operation, 'wrong-reading-plan-csrf-token'];
        }

        return $cases;
    }

    /** @return array{User, Book, ReadingPlan, DatabaseNotification, array<string, mixed>} */
    private function 操作の準備(string $operation): array
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $plan = $this->createPlan($user, $operation === 'store' ? null : $book);
        $other = $this->createPlan($user);
        foreach ([$plan, $other] as $existing) {
            $existing->forceFill(['created_at' => '2026-12-02 10:00:00', 'updated_at' => '2026-12-02 10:00:00'])->save();
            $this->assertDatabaseHas('reading_plans', [
                'id' => $existing->id, 'user_id' => $user->id, 'book_id' => $existing->book_id,
                'status' => 'in_progress', 'target_date' => '2026-12-10',
                'completed_at' => null, 'expired_at' => null, 'active_slot' => 1,
                'created_at' => '2026-12-02 10:00:00', 'updated_at' => '2026-12-02 10:00:00',
            ]);
        }
        $unread = null;
        foreach (['three_days_before' => false, 'on_due_date' => true] as $timing => $read) {
            $reminder = new ReadingPlanReminder($plan->id, $plan->book_id, $plan->book->title, '2026-12-10', $timing);
            $reminder->id = (string) Str::uuid();
            Notification::send($user, $reminder);
            $notice = $user->notifications()->findOrFail($reminder->id);
            $notice->forceFill([
                'created_at' => '2026-12-02 10:00:00',
                'updated_at' => $read ? '2026-12-02 11:00:00' : '2026-12-02 10:00:00',
                'read_at' => $read ? '2026-12-02 11:00:00' : null,
            ])->save();
            $notice = $notice->fresh();
            $this->assertSame($reminder->toDatabase($user), $notice->data);
            $this->assertSame(ReadingPlanReminder::class, $notice->type);
            $this->assertSame($user->getMorphClass(), $notice->notifiable_type);
            $this->assertSame($user->id, $notice->notifiable_id);
            $this->assertSame($read, $notice->read_at !== null);
            if (! $read) {
                $unread = $notice;
            }
        }
        $this->assertNotNull($unread);
        $this->assertDatabaseCount('reading_plans', 2);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('books', ['id' => $book->id]);
        if ($operation === 'store') {
            $this->assertSame(0, $user->readingPlans()->where('book_id', $book->id)->count());
        } else {
            $this->assertSame($book->id, $plan->book_id);
        }
        $payload = match ($operation) {
            'store' => ['book_id' => $book->id, 'target_date' => '2026-12-10'],
            'update' => ['target_date' => '2026-12-11'],
            default => [],
        };

        return [$user, $book, $plan, $unread, $payload];
    }

    /** @param array<string, mixed> $payload */
    private function 操作を送信(string $operation, ReadingPlan $plan, DatabaseNotification $notice, array $payload): TestResponse
    {
        return $operation === 'read'
            ? $this->post(route('notifications.read', $notice->id), $payload)
            : $this->writePlan($operation, $plan, $payload);
    }
}

class EnforcedReadingPlanCsrfMiddleware extends VerifyCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
