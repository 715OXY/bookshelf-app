<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReadingPlanFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());
        $this->assertSame('testing', $connection->selectOne('SELECT DATABASE() AS db')->db);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 12, 0, 0, 'UTC'));
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        try {
            $this->travelBack();
        } finally {
            parent::tearDown();
        }
    }

    public function test_会員と書籍と計画を双方向に取得し他の関連を混入しない(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $otherBook = Book::factory()->for($owner)->create();
        $first = $this->createPlan($owner, $book);
        $second = $this->createPlan($reader, $book);
        $third = $this->createPlan($owner, $otherBook);

        $this->assertTrue($first->fresh()->user->is($owner));
        $this->assertTrue($first->fresh()->book->is($book));
        $this->assertSame([$first->id, $third->id], $owner->readingPlans()->orderBy('id')->pluck('id')->all());
        $this->assertSame([$second->id], $reader->readingPlans()->pluck('id')->all());
        $this->assertSame([$first->id, $second->id], $book->readingPlans()->orderBy('id')->pluck('id')->all());
        $this->assertSame([$third->id], $otherBook->readingPlans()->pluck('id')->all());
    }

    #[DataProvider('statusScopeProvider')]
    public function test_状態絞り込みと並び順を本人の関連に適用できる(ReadingPlanStatus $status, array $positions): void
    {
        [$user, $plans] = $this->scopeFixture();
        $expected = array_map(fn (int $position): int => $plans[$position]->id, $positions);

        $this->assertSame($expected, $user->readingPlans()->inStatus($status)->orderedByTargetDate()->pluck('id')->all());
    }

    public static function statusScopeProvider(): array
    {
        return [
            '進行中' => [ReadingPlanStatus::InProgress, [3, 0]],
            '完了' => [ReadingPlanStatus::Completed, [1]],
            '期限切れ' => [ReadingPlanStatus::Expired, [2]],
        ];
    }

    public function test_期日昇順と同一期日の_id降順を守り暗黙の本人限定を行わない(): void
    {
        [$user, $plans] = $this->scopeFixture();
        $this->assertSame(
            [$plans[3]->id, $plans[2]->id, $plans[1]->id, $plans[0]->id],
            $user->readingPlans()->orderedByTargetDate()->pluck('id')->all()
        );

        $this->actingAs($user, 'web');
        $this->assertSame(
            [$plans[4]->id, $plans[3]->id, $plans[2]->id, $plans[1]->id, $plans[0]->id],
            ReadingPlan::query()->orderedByTargetDate()->pluck('id')->all()
        );
    }

    #[DataProvider('expirationDateProvider')]
    public function test_日本時間の基準日より前の進行中だけを抽出し引数を変更しない(
        string $input,
        string $timezone,
        array $positions
    ): void {
        $user = User::factory()->create();
        $plans = [];
        foreach (['2030-05-31', '2030-06-01', '2030-06-02', '2030-06-03'] as $date) {
            $plans[] = $this->createPlan($user, Book::factory()->for($user)->create(), ReadingPlanStatus::InProgress, $date);
        }
        $this->createPlan($user, $plans[0]->book, ReadingPlanStatus::Completed, '2030-05-30');
        $this->createPlan($user, $plans[0]->book, ReadingPlanStatus::Expired, '2030-05-30');
        $today = Carbon::parse($input, $timezone);
        $before = $today->format('Y-m-d H:i:s.u e');

        $this->assertSame(
            array_map(fn (int $position): int => $plans[$position]->id, $positions),
            ReadingPlan::query()->dueForExpiration($today)->orderBy('id')->pluck('id')->all()
        );
        $this->assertSame($before, $today->format('Y-m-d H:i:s.u e'));
    }

    public static function expirationDateProvider(): array
    {
        return [
            'UTC境界前' => ['2030-06-01 14:59:59', 'UTC', [0]],
            'UTC境界後' => ['2030-06-01 15:00:00', 'UTC', [0, 1]],
            '日本時間の当日' => ['2030-06-02 00:00:00', 'Asia/Tokyo', [0, 1]],
        ];
    }

    #[DataProvider('businessDateProvider')]
    public function test_業務日時の_db往復と再保存で時差を二重適用しない(
        string $attribute,
        string $utc,
        string $tokyo
    ): void {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, Book::factory()->for($user)->create());
        $plan->{$attribute} = new \DateTimeImmutable($tokyo, new \DateTimeZone('Asia/Tokyo'));
        $plan->save();

        $this->assertSame($utc, DB::table('reading_plans')->where('id', $plan->id)->value($attribute));
        $plan = $plan->fresh();
        $date = $plan->{$attribute};
        $this->assertInstanceOf(CarbonImmutable::class, $date);
        $this->assertSame('Asia/Tokyo', $date->getTimezone()->getName());
        $this->assertSame($tokyo, $date->format('Y-m-d H:i:s'));

        $plan->save();
        $this->assertSame($utc, DB::table('reading_plans')->where('id', $plan->id)->value($attribute));
        $plan->{$attribute} = $date;
        $plan->save();
        $this->assertSame($utc, DB::table('reading_plans')->where('id', $plan->id)->value($attribute));
        $plan->target_date = '2030-07-01';
        $plan->save();
        $this->assertSame($utc, DB::table('reading_plans')->where('id', $plan->id)->value($attribute));
        $this->assertSame($tokyo, $plan->fresh()->{$attribute}->format('Y-m-d H:i:s'));

        $plan->{$attribute} = null;
        $plan->save();
        $this->assertNull(DB::table('reading_plans')->where('id', $plan->id)->value($attribute));
        $this->assertNull($plan->fresh()->{$attribute});
    }

    public static function businessDateProvider(): array
    {
        return [
            '読了日境界' => ['completed_at', '2030-06-01 15:30:00', '2030-06-02 00:30:00'],
            '失効日境界' => ['expired_at', '2030-06-01 15:30:00', '2030-06-02 00:30:00'],
            '2038年以降の読了' => ['completed_at', '2040-01-01 15:30:00', '2040-01-02 00:30:00'],
            '2038年以降の失効' => ['expired_at', '2040-01-01 15:30:00', '2040-01-02 00:30:00'],
        ];
    }

    public function test_標準通知を_uuidと配列で保存し本人の未読既読関連を利用できる(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $plan = $this->createPlan($user, $book);
        $unread = $this->notification($user, $plan);
        $read = $this->notification($user, $plan, true);
        $this->notification($other, $this->createPlan($other, $book));

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $unread->id);
        $this->assertInstanceOf(DatabaseNotification::class, $user->notifications()->findOrFail($unread->id));
        $this->assertIsArray($unread->fresh()->data);
        $this->assertSame('発行時の書籍名', $unread->fresh()->data['book_title']);
        $this->assertSame('on_due_date', $unread->fresh()->data['timing']);
        $this->assertSame(2, $user->notifications()->count());
        $this->assertSame([$unread->id], $user->unreadNotifications()->pluck('id')->all());
        $this->assertSame([$read->id], $user->readNotifications()->pluck('id')->all());

        $unread->markAsRead();
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(2, $user->readNotifications()->count());
    }

    public function test_計画の物理削除後も通知の全保存値を保持する(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, Book::factory()->for($user)->create());
        $notification = $this->notification($user, $plan, true);
        $before = $this->snapshot(['notifications']);

        $plan->delete();

        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
        $this->assertSame($before, $this->snapshot(['notifications']));
        $this->assertSame('発行時の書籍名', $notification->fresh()->data['book_title']);
        $this->assertSame('2030-06-15', $notification->fresh()->data['target_date']);
    }

    #[DataProvider('deletionPathProvider')]
    public function test_既存書籍削除経路で全会員分の計画だけを削除し通知を保持する(string $channel, bool $failure): void
    {
        config(['app.debug' => false]);
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $otherBook = Book::factory()->for($reader)->create();
        $targets = [];
        foreach ([$owner, $reader] as $user) {
            foreach ([ReadingPlanStatus::InProgress, ReadingPlanStatus::Completed, ReadingPlanStatus::Expired] as $status) {
                $targets[] = $this->createPlan($user, $book, $status);
            }
        }
        $unrelated = $this->createPlan($reader, $otherBook);
        $this->notification($owner, $targets[0]);
        $this->notification($reader, $targets[5], true);
        $this->notification($reader, $unrelated, true);
        $before = $this->snapshot(['books', 'reading_plans', 'notifications']);
        $unrelatedBefore = $unrelated->fresh()->getRawOriginal();
        $connection = DB::connection();
        $original = $connection->getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $injected = false;
        $dispatcher->listen(QueryExecuted::class, function (QueryExecuted $event) use ($failure, &$injected): void {
            $sql = strtolower(str_replace('`', '', $event->sql));
            if ($failure && ! $injected && str_starts_with($sql, 'delete from books ')) {
                $injected = true;
                throw new RuntimeException('issue91-delete-rollback');
            }
        });
        $connection->setEventDispatcher($dispatcher);

        try {
            $response = $this->deleteBookThrough($channel, $owner, $book);
        } finally {
            $connection->setEventDispatcher($original);
        }

        $this->assertSame($failure, $injected);
        if ($failure) {
            $response->assertStatus(500)->assertHeaderMissing('Location');
            $this->assertSame($before, $this->snapshot(['books', 'reading_plans', 'notifications']));
        } else {
            if ($channel === 'web') {
                $response->assertRedirect(route('books.index'))->assertSessionHas('success', '書籍を削除しました。');
            } else {
                $response->assertNoContent();
            }
            $this->assertDatabaseMissing('books', ['id' => $book->id]);
            foreach ($targets as $target) {
                $this->assertDatabaseMissing('reading_plans', ['id' => $target->id]);
            }
            $this->assertSame($unrelatedBefore, $unrelated->fresh()->getRawOriginal());
            $this->assertSame($before['notifications'], $this->snapshot(['notifications'])['notifications']);
            $this->assertDatabaseCount('reading_plans', 1);
        }
    }

    public static function deletionPathProvider(): array
    {
        return [
            'Web成功' => ['web', false],
            'API成功' => ['api', false],
            'Web削除後の障害' => ['web', true],
            'API削除後の障害' => ['api', true],
        ];
    }

    private function createPlan(
        User $user,
        Book $book,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress,
        string $date = '2030-06-15'
    ): ReadingPlan {
        $plan = new ReadingPlan(['book_id' => $book->id, 'target_date' => $date]);
        $plan->user()->associate($user);
        $plan->status = $status;
        $plan->save();

        return $plan;
    }

    private function scopeFixture(): array
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $secondBook = Book::factory()->for($user)->create();

        return [$user, [
            $this->createPlan($user, $book, ReadingPlanStatus::InProgress, '2030-06-20'),
            $this->createPlan($user, $book, ReadingPlanStatus::Completed, '2030-06-10'),
            $this->createPlan($user, $book, ReadingPlanStatus::Expired, '2030-06-10'),
            $this->createPlan($user, $secondBook, ReadingPlanStatus::InProgress, '2030-06-10'),
            $this->createPlan($other, $book, ReadingPlanStatus::InProgress, '2030-06-01'),
        ]];
    }

    private function notification(User $user, ReadingPlan $plan, bool $read = false): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\Fixtures\\ReadingPlanReminder',
            'data' => [
                'timing' => 'on_due_date', 'title' => '読書計画のお知らせ', 'body' => '発行時の通知本文',
                'reading_plan_id' => $plan->id, 'book_id' => $plan->book_id,
                'book_title' => '発行時の書籍名', 'target_date' => '2030-06-15',
            ],
            'read_at' => $read ? '2026-12-03 01:00:00' : null,
        ]);
    }

    private function deleteBookThrough(string $channel, User $owner, Book $book): TestResponse
    {
        if ($channel === 'web') {
            return $this->actingAs($owner, 'web')->delete(route('books.destroy', $book));
        }

        $issued = $owner->createToken('issue91-foundation', ['*'], now()->addHour());

        return $this->withToken($issued->plainTextToken)->deleteJson(route('api.v1.books.destroy', $book));
    }

    private function snapshot(array $tables): array
    {
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()
                ->map(fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }
}
