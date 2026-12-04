<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BookSeeder;
use Database\Seeders\GenreSeeder;
use Database\Seeders\ReadingPlanSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReadingPlanSeederTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        // CreatesApplicationの確認後、Migration前にも既存方針と同じ条件を確認する。
        $this->assertTrue(app()->environment('testing'));
        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());
        $this->assertSame('testing', $connection->selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame(0, $connection->transactionLevel());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 11, 0, 0, 'UTC'));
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

    #[DataProvider('factoryStateProvider')]
    public function test_factoryの関連と状態と日本時間および_utc保存値が整合する(bool $completed): void
    {
        $factory = ReadingPlan::factory();
        $plan = ($completed ? $factory->completed() : $factory)->create()->fresh();
        $row = (array) DB::table('reading_plans')->where('id', $plan->id)->first();

        $this->assertInstanceOf(User::class, $plan->user);
        $this->assertInstanceOf(Book::class, $plan->book);
        $this->assertSame($plan->user->id, $row['user_id']);
        $this->assertSame($plan->book->id, $row['book_id']);
        $this->assertSame($completed ? ReadingPlanStatus::Completed : ReadingPlanStatus::InProgress, $plan->status);
        $this->assertSame($completed ? '2026-11-23' : '2026-12-06', $row['target_date']);
        $this->assertSame($row['target_date'], $plan->target_date->format('Y-m-d'));
        $this->assertSame($completed ? '2026-11-27 15:00:00' : null, $row['completed_at']);
        $this->assertSame($completed ? '2026-11-28 00:00:00' : null, $plan->completed_at?->format('Y-m-d H:i:s'));
        $this->assertNull($row['expired_at']);
        $this->assertNull($plan->expired_at);
        $this->assertSame($completed ? null : 1, $row['active_slot']);
    }

    public static function factoryStateProvider(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('calendarProvider')]
    public function test_公式六件を固定した日本時間基準で生成し親データを保持する(
        string $utc, array $dates, string $completedUtc, string $completedTokyo
    ): void {
        $this->travelTo(new CarbonImmutable($utc, 'UTC'));
        $this->parents(true);
        $before = $this->snapshot();
        $yamada = User::where('email', 'yamada@example.com')->sole();
        $suzuki = User::where('email', 'suzuki@example.com')->sole();
        $this->assertGreaterThan(1, $yamada->id);
        $this->assertGreaterThan(1, Book::where('isbn', '9784101010014')->sole()->id);

        app(ReadingPlanSeeder::class)->run();

        $plans = ReadingPlan::with('book')->orderBy('id')->get();
        $this->assertCount(6, $plans);
        $this->assertSame(6, $plans->pluck('book_id')->unique()->count());
        $this->assertSame(5, $yamada->readingPlans()->count());
        $this->assertSame(1, $suzuki->readingPlans()->count());
        $this->assertSame(5, $plans->where('status', ReadingPlanStatus::InProgress)->count());
        $this->assertSame(1, $plans->where('status', ReadingPlanStatus::Completed)->count());
        $this->assertSame(0, $plans->where('status', ReadingPlanStatus::Expired)->count());
        $this->assertSame([
            '9784101010014', '9784422100524', '9784873115658',
            '9784863940246', '9784101010021', '9784309226712',
        ], $plans->pluck('book.isbn')->all());
        foreach ($plans as $index => $plan) {
            $row = (array) DB::table('reading_plans')->where('id', $plan->id)->first();
            $this->assertSame($index === 5 ? $suzuki->id : $yamada->id, $row['user_id']);
            $this->assertNotSame($row['user_id'], $plan->book->user_id);
            $this->assertSame($dates[$index], $row['target_date']);
            $this->assertSame($index === 4 ? 'completed' : 'in_progress', $row['status']);
            $this->assertSame($index === 4 ? $completedUtc : null, $row['completed_at']);
            $this->assertSame($index === 4 ? $completedTokyo : null, $plan->completed_at?->format('Y-m-d H:i:s'));
            $this->assertNull($row['expired_at']);
            $this->assertSame($index === 4 ? null : 1, $row['active_slot']);
        }
        $after = $this->snapshot();
        foreach (['users', 'books', 'notifications'] as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public static function calendarProvider(): array
    {
        return [
            ['2026-12-03 14:59:59', ['2026-12-06', '2026-12-03', '2026-11-30', '2026-12-10', '2026-11-23', '2026-12-08'], '2026-11-27 15:00:00', '2026-11-28 00:00:00'],
            ['2026-12-03 15:00:00', ['2026-12-07', '2026-12-04', '2026-12-01', '2026-12-11', '2026-11-24', '2026-12-09'], '2026-11-28 15:00:00', '2026-11-29 00:00:00'],
            ['2026-02-28 15:00:00', ['2026-03-04', '2026-03-01', '2026-02-26', '2026-03-08', '2026-02-19', '2026-03-06'], '2026-02-23 15:00:00', '2026-02-24 00:00:00'],
            ['2026-12-31 15:00:00', ['2027-01-04', '2027-01-01', '2026-12-29', '2027-01-08', '2026-12-22', '2027-01-06'], '2026-12-26 15:00:00', '2026-12-27 00:00:00'],
        ];
    }

    #[DataProvider('invalidParentsProvider')]
    public function test_必須データ不足や識別不整合は書込み前に停止し全保存値を保持する(string $condition, string $message): void
    {
        $this->parents();
        if (in_array($condition, ['missing_yamada', 'missing_suzuki'], true)) {
            $email = $condition === 'missing_yamada' ? 'yamada@example.com' : 'suzuki@example.com';
            User::where('email', $email)->sole()->delete();
        } elseif ($condition === 'name') {
            User::where('email', 'yamada@example.com')->update(['name' => '変更された名前']);
        } elseif ($condition === 'book') {
            Book::where('isbn', '9784873115658')->sole()->delete();
        }
        $this->history();
        $before = $this->snapshot();
        $this->assertSeederFailure($message);
        $this->assertSame($before, $this->snapshot());
    }

    public static function invalidParentsProvider(): array
    {
        return [
            ['missing_yamada', '必須会員が存在しません：yamada@example.com'],
            ['missing_suzuki', '必須会員が存在しません：suzuki@example.com'],
            ['name', '必須会員のemailとnameが一致しません：yamada@example.com'],
            ['book', '必須書籍が存在しません：ISBN 9784873115658'],
        ];
    }

    public function test_書名変更後も_isbnで公式六件を生成し既存書籍の全カラムを保持する(): void
    {
        $this->parents();
        $book = Book::where('isbn', '9784101010014')->sole();
        $book->update(['title' => '変更済み書名']);
        $before = $this->snapshot();
        $yamada = User::where('email', 'yamada@example.com')->sole();
        $suzuki = User::where('email', 'suzuki@example.com')->sole();

        app(ReadingPlanSeeder::class)->run();

        $plans = ReadingPlan::with('book')->orderBy('id')->get();
        $rows = $this->snapshot();
        $this->assertCount(6, $plans);
        $this->assertSame(6, $plans->pluck('book_id')->unique()->count());
        $this->assertSame([
            '9784101010014', '9784422100524', '9784873115658',
            '9784863940246', '9784101010021', '9784309226712',
        ], $plans->pluck('book.isbn')->all());
        $this->assertSame([$yamada->id, $yamada->id, $yamada->id, $yamada->id, $yamada->id, $suzuki->id], $plans->pluck('user_id')->all());
        $this->assertSame($book->id, $plans->first()->book_id);
        $this->assertSame('変更済み書名', $plans->first()->book->title);
        $this->assertSame(['2026-12-06', '2026-12-03', '2026-11-30', '2026-12-10', '2026-11-23', '2026-12-08'], array_column($rows['reading_plans'], 'target_date'));
        $this->assertSame(['in_progress', 'in_progress', 'in_progress', 'in_progress', 'completed', 'in_progress'], array_column($rows['reading_plans'], 'status'));
        $this->assertSame([null, null, null, null, '2026-11-27 15:00:00', null], array_column($rows['reading_plans'], 'completed_at'));
        $this->assertSame([null, null, null, null, null, null], array_column($rows['reading_plans'], 'expired_at'));
        $this->assertSame([1, 1, 1, 1, null, 1], array_column($rows['reading_plans'], 'active_slot'));
        foreach (['users', 'books', 'notifications'] as $table) {
            $this->assertSame($before[$table], $rows[$table]);
        }
    }

    public function test_既存計画があれば計画と通知を含む全保存値を保持して停止する(): void
    {
        $this->parents();
        ReadingPlan::factory()->create();
        $this->history();
        $before = $this->snapshot();
        $this->assertSeederFailure('ReadingPlanSeederはreading_plansが空の場合のみ実行できます。');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_三件目の保存障害は先行二件を戻しガードと_dispatcherを復元する(): void
    {
        $this->parents();
        $this->history();
        $before = $this->snapshot();
        $guardedBefore = ReadingPlan::isUnguarded();
        $this->assertFalse($guardedBefore);
        $original = ReadingPlan::getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $injected = false;
        $dispatcher->listen('eloquent.creating: '.ReadingPlan::class, function () use (&$injected): void {
            if (DB::table('reading_plans')->count() === 2) {
                $injected = true;
                throw new RuntimeException('issue94-third-create-failure');
            }
        });
        ReadingPlan::setEventDispatcher($dispatcher);
        try {
            // Seeder自身の局所unguardedを確認するため、SeedCommandの外側で呼ぶ。
            $this->assertSeederFailure('issue94-third-create-failure');
            $guardedAfter = ReadingPlan::isUnguarded();
        } finally {
            ReadingPlan::setEventDispatcher($original);
            // 復元不備を検出しつつ、失敗時にも後続テストへガード状態を漏らさない。
            $guardedBefore ? ReadingPlan::unguard() : ReadingPlan::reguard();
        }
        $this->assertTrue($injected);
        $this->assertSame($guardedBefore, $guardedAfter);
        $this->assertSame($original, ReadingPlan::getEventDispatcher());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_新規_id六件から失効と三通知を成立させ認可と同日再実行を接続する(): void
    {
        $this->parents();
        app(ReadingPlanSeeder::class)->run();
        $this->assertSame([1, 2, 3, 4, 5, 6], ReadingPlan::orderBy('id')->pluck('id')->all());
        $yamada = User::where('email', 'yamada@example.com')->sole();
        $suzuki = User::where('email', 'suzuki@example.com')->sole();
        $before = $this->snapshot();
        $this->actingAs($yamada, 'web')->get('/reading-plans/6/edit')->assertForbidden();
        $this->assertSame($before, $this->snapshot());
        $this->actingAs($suzuki, 'web')->get('/reading-plans/6/edit')->assertOk();
        $this->assertSame($before, $this->snapshot());

        $this->artisan('reading-plans:send-reminders')->assertExitCode(0)->run();

        $after = $this->snapshot();
        $expectedPlans = $before['reading_plans'];
        $expectedPlans[2] = array_replace($expectedPlans[2], [
            'status' => 'expired', 'expired_at' => '2026-12-03 11:00:00', 'active_slot' => null,
        ]);
        $this->assertSame($expectedPlans, $after['reading_plans']);
        $this->assertSame(4, ReadingPlan::where('status', 'in_progress')->count());
        $this->assertSame(1, ReadingPlan::where('status', 'completed')->count());
        $this->assertSame(1, ReadingPlan::where('status', 'expired')->count());
        $this->assertDatabaseCount('notifications', 3);
        $notices = $yamada->notifications()->get()->keyBy('data.reading_plan_id');
        $this->assertCount(3, $notices);
        $this->assertSame(0, $suzuki->notifications()->count());
        foreach ([1 => 'three_days_before', 2 => 'on_due_date', 3 => 'three_days_after'] as $id => $timing) {
            $notice = $notices->get($id);
            $this->assertNotNull($notice);
            $plan = ReadingPlan::with('book')->findOrFail($id);
            $this->assertSame($timing, $notice->data['timing']);
            $this->assertSame($id, $notice->data['reading_plan_id']);
            $this->assertSame($plan->book_id, $notice->data['book_id']);
            $this->assertSame($plan->book->title, $notice->data['book_title']);
            $this->assertSame($before['reading_plans'][$id - 1]['target_date'], $notice->data['target_date']);
            $this->assertSame($yamada->getMorphClass(), $notice->notifiable_type);
            $this->assertSame($yamada->id, $notice->notifiable_id);
        }
        $this->assertSame($before['users'], $after['users']);
        $this->assertSame($before['books'], $after['books']);
        $notice = $notices->get(1);
        $this->actingAs($yamada, 'web')->post(route('notifications.read', $notice->id))
            ->assertRedirect(route('notifications.index'));
        $read = $this->snapshot();
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 12, 0, 0, 'UTC'));
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0)->run();
        $this->assertSame($read, $this->snapshot());
        $this->assertSame(1, $yamada->readNotifications()->count());
        $this->assertSame(2, $yamada->unreadNotifications()->count());
    }

    private function parents(bool $shiftIds = false): void
    {
        if ($shiftIds) {
            User::factory()->create();
            Book::factory()->create();
        }
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        // 計画所有者とは異なる登録者に統一しても、ISBN割当が成立することを確認する。
        $owner = User::where('email', 'tanaka@example.com')->sole();
        Book::query()->update(['user_id' => $owner->id]);
    }

    private function history(): void
    {
        $user = User::where('email', 'tanaka@example.com')->sole();
        $user->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'FixtureNotification',
            'data' => ['title' => '保持対象', 'body' => '既存通知', 'timing' => 'on_due_date'],
            'read_at' => '2026-12-02 00:00:00',
        ]);
    }

    private function assertSeederFailure(string $message): void
    {
        try {
            app(ReadingPlanSeeder::class)->run();
            $this->fail('Seederが指定の例外で停止しませんでした。');
        } catch (RuntimeException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function snapshot(): array
    {
        $rows = [];
        foreach (['users', 'books', 'reading_plans', 'notifications'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }
}
