<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class ReadingPlanReminderTest extends ReadingPlanHttpTestCase
{
    #[DataProvider('targetProvider')]
    public function test_対象状態と日付だけに同期通知し失効と業務日時を正しく保存する(
        ReadingPlanStatus $status, string $date, ?string $timing, string $expectedStatus
    ): void {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create(['title' => '発行時の書名']);
        $plan = $this->createPlan($user, $book, $status, $date);
        // DATEの表現・カラム順・生成列を含め、実行前後ともDB保存値で比較する。
        $before = (array) DB::table('reading_plans')->where('id', $plan->id)->first();

        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);

        $expected = array_replace($before, ['status' => $expectedStatus]);
        if ($status === ReadingPlanStatus::InProgress && $expectedStatus === 'expired') {
            $expected['expired_at'] = '2026-12-03 12:34:56';
            $expected['active_slot'] = null;
        }
        $this->assertSame($expected, (array) DB::table('reading_plans')->where('id', $plan->id)->first());
        $this->assertDatabaseCount('notifications', $timing === null ? 0 : 1);
        if ($timing === null) {
            return;
        }

        $notice = $user->notifications()->sole();
        $title = match ($timing) {
            'three_days_before' => '読書計画の期日まであと3日です',
            'on_due_date' => '読書計画の期日当日です',
            'three_days_after' => '読書計画の期日から3日が経過しました',
        };
        $body = '『発行時の書名』の読書計画の期日は'.$date.'です。';
        if ($timing === 'three_days_after') {
            $body .= '読書計画の見直しをご検討ください。';
        }
        $this->assertSame([
            'timing' => $timing, 'title' => $title, 'body' => $body,
            'reading_plan_id' => $plan->id, 'book_id' => $book->id,
            'book_title' => '発行時の書名', 'target_date' => $date,
        ], $notice->data);
        $this->assertSame(ReadingPlanReminder::class, $notice->type);
        $this->assertSame($user->getMorphClass(), $notice->notifiable_type);
        $this->assertSame($user->id, $notice->notifiable_id);
        $this->assertTrue($notice->unread());
        $this->assertTrue(Str::isUuid($notice->id));
    }

    public static function targetProvider(): array
    {
        return [
            [ReadingPlanStatus::InProgress, '2026-12-06', 'three_days_before', 'in_progress'],
            [ReadingPlanStatus::InProgress, '2026-12-03', 'on_due_date', 'in_progress'],
            [ReadingPlanStatus::InProgress, '2026-11-30', 'three_days_after', 'expired'],
            [ReadingPlanStatus::Expired, '2026-11-30', 'three_days_after', 'expired'],
            [ReadingPlanStatus::Completed, '2026-12-06', null, 'completed'],
            [ReadingPlanStatus::Completed, '2026-12-03', null, 'completed'],
            [ReadingPlanStatus::Completed, '2026-11-30', null, 'completed'],
            [ReadingPlanStatus::Expired, '2026-12-06', null, 'expired'],
            [ReadingPlanStatus::Expired, '2026-12-03', null, 'expired'],
            [ReadingPlanStatus::InProgress, '2026-12-02', null, 'expired'],
            [ReadingPlanStatus::InProgress, '2026-12-01', null, 'expired'],
            [ReadingPlanStatus::InProgress, '2026-11-29', null, 'expired'],
            [ReadingPlanStatus::InProgress, '2026-12-04', null, 'in_progress'],
            [ReadingPlanStatus::InProgress, '2026-12-05', null, 'in_progress'],
            [ReadingPlanStatus::InProgress, '2026-12-07', null, 'in_progress'],
        ];
    }

    public function test_同日と既読後の再実行で通知と既存日時を変更しない(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-11-30');
        // 既存の業務日時は、自動失効対象であっても上書きしない。
        $plan->expired_at = '2026-12-01 01:02:03';
        $plan->completed_at = '2026-11-01 00:00:00';
        $plan->save();
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $notice = $user->notifications()->sole();
        $notice->markAsRead();
        $before = $this->snapshot();
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 13, 0, 0, 'UTC'));

        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('2026-12-01 01:02:03', $plan->fresh()->getRawOriginal('expired_at'));
        $this->assertSame('2026-11-01 00:00:00', $plan->fresh()->getRawOriginal('completed_at'));
    }

    public function test_期日変更では新しい通知を許可し元の通知済み期日への再開では再送しない(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-12-03');
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $original = $user->notifications()->sole();
        $original->markAsRead();
        $before = $original->fresh()->getRawOriginal();
        $this->actingAs($user, 'web')->put(route('reading-plans.update', $plan), ['target_date' => '2026-12-04'])
            ->assertRedirect(route('reading-plans.index'));
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 11, 0, 0, 'UTC'));
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 2);

        // 同じ暦日に別実行した状況を固定日時で再現し、通知済み期日へ再開する。
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 13, 0, 0, 'UTC'));
        $plan->refresh();
        $plan->status = ReadingPlanStatus::Expired;
        $plan->expired_at = '2026-12-03 12:00:00';
        $plan->save();
        $this->put(route('reading-plans.update', $plan), ['target_date' => '2026-12-03'])
            ->assertRedirect(route('reading-plans.index'));
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame($before, $original->fresh()->getRawOriginal());
        $this->assertNull($plan->fresh()->expired_at);
        $this->assertSame(['2026-12-03', '2026-12-04'], $user->notifications()->reorder()->orderBy('created_at')
            ->get()->pluck('data.target_date')->all());
    }

    #[DataProvider('deduplicationProvider')]
    public function test_送信済み判定は通知先_morphと_idとクラスと計画と期日と_timingを区別する(string $different): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-12-03');
        $reminder = new ReadingPlanReminder($plan->id, $plan->book_id, $plan->book->title, '2026-12-03', 'on_due_date');
        Notification::send($user, $reminder);
        $notice = $user->notifications()->sole();
        $data = $notice->data;
        if ($different === 'morph') {
            $notice->notifiable_type = Book::class;
        } elseif ($different === 'recipient') {
            $notice->notifiable_id = User::factory()->create()->id;
        } elseif ($different === 'class') {
            $notice->type = 'FixtureNotification';
        } else {
            $data[$different] = match ($different) {
                'reading_plan_id' => $plan->id + 1000,
                'target_date' => '2026-12-02',
                'timing' => 'three_days_before',
            };
            $notice->data = $data;
        }
        $notice->save();

        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(1, $user->notifications()->where('type', ReadingPlanReminder::class)
            ->where('data->reading_plan_id', $plan->id)->where('data->target_date', '2026-12-03')
            ->where('data->timing', 'on_due_date')->count());
    }

    public static function deduplicationProvider(): array
    {
        return [['morph'], ['recipient'], ['class'], ['reading_plan_id'], ['target_date'], ['timing']];
    }

    #[DataProvider('failureProvider')]
    public function test_通知保存前後の障害は当該通知だけを戻し同日再実行で回復する(bool $afterInsert): void
    {
        $user = User::factory()->create();
        $first = $this->createPlan($user, date: '2026-12-03');
        $second = $this->createPlan($user, date: '2026-11-30');
        $injected = false;
        $operation = function (): void {
            try {
                $this->artisan('reading-plans:send-reminders')->run();
                $this->fail('通知保存障害がコマンド呼出元へ伝播していません。');
            } catch (RuntimeException $exception) {
                $this->assertSame('issue93-notification-failure', $exception->getMessage());
            }
        };
        if ($afterInsert) {
            $this->withQueryListener(function (QueryExecuted $event) use (&$injected): void {
                if (! $injected && str_starts_with(strtolower(str_replace('`', '', $event->sql)), 'insert into notifications ')
                    && DB::table('notifications')->count() === 2) {
                    $injected = true;
                    throw new RuntimeException('issue93-notification-failure');
                }
            }, $operation);
        } else {
            $original = DatabaseNotification::getEventDispatcher();
            $this->assertNotNull($original);
            $dispatcher = clone $original;
            $dispatcher->listen('eloquent.creating: '.DatabaseNotification::class,
                function (DatabaseNotification $notice) use ($second, &$injected): void {
                    if ($notice->data['reading_plan_id'] === $second->id) {
                        $injected = true;
                        throw new RuntimeException('issue93-notification-failure');
                    }
                });
            DatabaseNotification::setEventDispatcher($dispatcher);
            try {
                $operation();
            } finally {
                DatabaseNotification::setEventDispatcher($original);
            }
        }
        $this->assertTrue($injected);
        $this->assertSame('expired', $second->fresh()->getRawOriginal('status'));
        $this->assertSame('2026-12-03 12:34:56', $second->fresh()->getRawOriginal('expired_at'));
        $this->assertDatabaseCount('notifications', 1);
        $saved = $user->notifications()->sole()->getRawOriginal();
        $this->assertSame($first->id, $user->notifications()->sole()->data['reading_plan_id']);
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame($saved, DatabaseNotification::findOrFail($saved['id'])->getRawOriginal());
    }

    public static function failureProvider(): array
    {
        return [[false], [true]];
    }

    public function test_未実行日の通知を追送せず古い進行中の失効だけを処理する(): void
    {
        $user = User::factory()->create();
        $missedBefore = $this->createPlan($user, date: '2026-12-05');
        $missedDue = $this->createPlan($user, date: '2026-12-02');
        $missedAfter = $this->createPlan($user, date: '2026-11-29');
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('in_progress', $missedBefore->fresh()->getRawOriginal('status'));
        foreach ([$missedDue, $missedAfter] as $plan) {
            $this->assertSame('expired', $plan->fresh()->getRawOriginal('status'));
            $this->assertSame('2026-12-03 12:34:56', $plan->fresh()->getRawOriginal('expired_at'));
        }
    }

    public function test_実行途中で日本時間の日付が変わっても開始時の基準日を維持する(): void
    {
        $user = User::factory()->create();
        $first = $this->createPlan($user, date: '2026-12-04');
        $second = $this->createPlan($user, date: '2026-12-07');
        $this->createPlan($user, date: '2026-12-05');
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 15, 0, 0, 'UTC'));
        $original = DatabaseNotification::getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $dispatcher->listen('eloquent.created: '.DatabaseNotification::class, function (): void {
            $this->travelTo(CarbonImmutable::create(2026, 12, 4, 15, 0, 1, 'UTC'));
        });
        DatabaseNotification::setEventDispatcher($dispatcher);
        try {
            $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        } finally {
            DatabaseNotification::setEventDispatcher($original);
        }
        $this->assertSame([$first->id, $second->id], $user->notifications()->reorder()->orderBy('created_at')
            ->get()->pluck('data.reading_plan_id')->all());
        $this->assertDatabaseCount('notifications', 2);
    }

    #[DataProvider('changedCandidateProvider')]
    public function test_候補抽出後の読了や期日変更や削除をロック後に再確認する(bool $expiration, string $change): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: $expiration ? '2026-11-30' : '2026-12-03');
        $changed = false;
        $this->withPlanEvent('retrieved', function (ReadingPlan $candidate) use ($plan, $change, &$changed): void {
            // select('id')で候補を取得した直後、ロック前の確定変更を再現する。
            if ($changed || $candidate->id !== $plan->id || array_key_exists('status', $candidate->getAttributes())) {
                return;
            }
            $changed = true;
            match ($change) {
                'complete' => DB::table('reading_plans')->where('id', $plan->id)
                    ->update(['status' => 'completed', 'completed_at' => '2026-12-03 12:00:00']),
                'date' => DB::table('reading_plans')->where('id', $plan->id)->update(['target_date' => '2026-12-20']),
                'plan' => DB::table('reading_plans')->where('id', $plan->id)->delete(),
                'book' => DB::table('books')->where('id', $plan->book_id)->delete(),
            };
        }, fn () => $this->artisan('reading-plans:send-reminders')->assertExitCode(0)->run());
        $this->assertTrue($changed);
        $this->assertDatabaseCount('notifications', 0);
        if ($change === 'complete') {
            $this->assertDatabaseHas('reading_plans', ['id' => $plan->id, 'status' => 'completed',
                'completed_at' => '2026-12-03 12:00:00', 'expired_at' => null]);
        } elseif ($change === 'date') {
            $this->assertDatabaseHas('reading_plans', ['id' => $plan->id, 'target_date' => '2026-12-20',
                'status' => 'in_progress', 'expired_at' => null]);
        } else {
            $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
        }
    }

    public static function changedCandidateProvider(): array
    {
        $cases = [];
        foreach ([false, true] as $expiration) {
            foreach (['complete', 'date', 'plan', 'book'] as $change) {
                $cases[] = [$expiration, $change];
            }
        }

        return $cases;
    }

    public function test_失効が先に確定した計画の読了は既存_crudが拒否する(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-12-02');
        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->actingAs($user, 'web')->post(route('reading-plans.complete', $plan))->assertForbidden();
        $this->assertDatabaseHas('reading_plans', ['id' => $plan->id, 'status' => 'expired', 'completed_at' => null]);
    }

    public function test_ロック前に保存された通知を再確認し既読でも重複させない(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-12-03');
        $saved = null;
        $this->withPlanEvent('retrieved', function (ReadingPlan $candidate) use ($user, $plan, &$saved): void {
            if ($saved !== null || $candidate->id !== $plan->id || array_key_exists('status', $candidate->getAttributes())) {
                return;
            }
            Notification::send($user, new ReadingPlanReminder($plan->id, $plan->book_id, '他実行の発行時書名',
                '2026-12-03', 'on_due_date'));
            $notice = $user->notifications()->sole();
            $notice->markAsRead();
            $saved = $notice->fresh()->getRawOriginal();
        }, fn () => $this->artisan('reading-plans:send-reminders')->assertExitCode(0)->run());
        $this->assertNotNull($saved);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame($saved, $user->notifications()->sole()->getRawOriginal());
    }

    public function test_保存時の最新書名で通知し計画ロックと重複確認を同じトランザクションで行う(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: '2026-12-03');
        $changed = false;
        $locked = false;
        $checked = false;
        // RefreshDatabaseの外側とは別に、Serviceの業務トランザクションを確認する。
        $outerLevel = DB::transactionLevel();
        $this->assertGreaterThanOrEqual(1, $outerLevel);
        $this->withPlanEvent('retrieved', function (ReadingPlan $candidate) use ($plan, &$changed): void {
            if (! $changed && $candidate->id === $plan->id && ! array_key_exists('status', $candidate->getAttributes())) {
                $changed = true;
                DB::table('books')->where('id', $plan->book_id)->update(['title' => '保存直前の書名']);
            }
        }, function () use (&$locked, &$checked, $outerLevel): void {
            // PendingCommandを返すだけではDispatcher復元後に実行されるため、監視中に実行する。
            $this->withQueryListener(function (QueryExecuted $event) use (&$locked, &$checked, $outerLevel): void {
                $sql = strtolower($event->sql);
                if (str_contains($sql, 'from `reading_plans`') && str_contains($sql, 'for update')) {
                    $locked = true;
                    $this->assertSame($outerLevel + 1, $event->connection->transactionLevel());
                }
                if (str_contains($sql, 'from `notifications`') && str_contains($sql, 'json_extract')) {
                    $checked = true;
                    $this->assertTrue($locked);
                    $this->assertStringContainsString('for update', $sql);
                    $this->assertSame($outerLevel + 1, $event->connection->transactionLevel());
                }
                if (str_starts_with(str_replace('`', '', $sql), 'insert into notifications ')) {
                    $this->assertTrue($checked);
                    $this->assertSame($outerLevel + 1, $event->connection->transactionLevel());
                }
            }, fn () => $this->artisan('reading-plans:send-reminders')->assertExitCode(0)->run());
        });
        $this->assertTrue($changed);
        $this->assertTrue($checked);
        $notice = $user->notifications()->sole();
        $this->assertSame('保存直前の書名', $notice->data['book_title']);
        $this->assertStringContainsString('『保存直前の書名』', $notice->data['body']);
    }

    public function test_失効対象がチャンク境界を超えても対象集合の縮小で読み飛ばさない(): void
    {
        // 200件の処理境界を一つ越えるデータで、OFFSET走査への退行を検出する。
        $users = User::factory()->count(201)->create();
        $book = Book::factory()->for($users->first())->create();
        $rows = $users->map(fn (User $user): array => [
            'user_id' => $user->id, 'book_id' => $book->id,
            'target_date' => '2026-12-02', 'status' => 'in_progress',
        ])->all();
        DB::table('reading_plans')->insert($rows);

        $this->artisan('reading-plans:send-reminders')->assertExitCode(0);
        $this->assertSame(201, ReadingPlan::query()->where('status', 'expired')
            ->where('expired_at', '2026-12-03 12:34:56')->count());
        $this->assertSame(0, ReadingPlan::query()->where('status', 'in_progress')->count());
        $this->assertDatabaseCount('notifications', 0);
    }

    private function withQueryListener(Closure $listener, Closure $operation): mixed
    {
        $connection = DB::connection();
        $original = $connection->getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $dispatcher->listen(QueryExecuted::class, $listener);
        $connection->setEventDispatcher($dispatcher);
        try {
            return $operation();
        } finally {
            $connection->setEventDispatcher($original);
        }
    }
}
