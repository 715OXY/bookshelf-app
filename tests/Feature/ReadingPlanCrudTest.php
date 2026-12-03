<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadingPlanCrudTest extends ReadingPlanHttpTestCase
{
    public function test_本人の空一覧と既存ナビゲーションからの導線を表示する(): void
    {
        $user = User::factory()->create();
        $other = $this->createPlan(User::factory()->create());
        $this->actingAs($user, 'web');

        $response = $this->get(route('reading-plans.index'))->assertOk()->assertViewIs('reading-plans.index');
        $this->assertTrue($response->viewData('readingPlans')->isEmpty());
        $this->assertSame('', $response->viewData('currentStatus'));
        $response->assertSeeText('該当する読書計画はありません。')->assertDontSeeText($other->book->title);
        $this->get(route('books.index'))->assertOk()->assertSee(route('reading-plans.index'), false);
    }

    #[DataProvider('filterProvider')]
    public function test_本人だけを状態と期日昇順_id降順で一覧取得する(mixed $status, array $positions, string $selected): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $plans = [
            $this->createPlan($user, $book, date: '2026-12-12'),
            $this->createPlan($user, $book, ReadingPlanStatus::Completed),
            $this->createPlan($user, $book, ReadingPlanStatus::Expired),
            $this->createPlan($user),
        ];
        $this->createPlan(User::factory()->create(), $book, date: '2026-12-01');
        $query = http_build_query(['status' => $status]);
        $response = $this->actingAs($user, 'web')->get(route('reading-plans.index').'?'.$query)->assertOk();
        $list = $response->viewData('readingPlans');

        $this->assertSame(array_map(fn (int $i): int => $plans[$i]->id, $positions), $list->modelKeys());
        $this->assertSame($selected, $response->viewData('currentStatus'));
        foreach ($list as $plan) {
            $this->assertTrue($plan->relationLoaded('book'));
        }
    }

    public static function filterProvider(): array
    {
        return [
            '省略' => [null, [3, 2, 1, 0], ''],
            '空文字' => ['', [3, 2, 1, 0], ''],
            '進行中' => ['in_progress', [3, 0], 'in_progress'],
            '完了' => ['completed', [1], 'completed'],
            '期限切れ' => ['expired', [2], 'expired'],
            '未知値' => ['unknown', [3, 2, 1, 0], ''],
            '大小文字違い' => ['IN_PROGRESS', [3, 2, 1, 0], ''],
            '配列' => [['completed'], [3, 2, 1, 0], ''],
            '入れ子配列' => [[['completed']], [3, 2, 1, 0], ''],
            '数値' => [123, [3, 2, 1, 0], ''],
        ];
    }

    #[DataProvider('bookCountProvider')]
    public function test_登録画面は登録者を限定せず全書籍を選択可能にする(int $count): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count($count)->create();
        $response = $this->actingAs($user, 'web')->get(route('reading-plans.create'))
            ->assertOk()->assertViewIs('reading-plans.create');

        $this->assertEqualsCanonicalizing($books->modelKeys(), $response->viewData('books')->modelKeys());
        foreach ($books as $book) {
            $response->assertSeeText($book->title)->assertSeeText($book->author);
        }
    }

    public static function bookCountProvider(): array
    {
        return [[0], [2]];
    }

    #[DataProvider('historyProvider')]
    public function test_他会員の書籍でも本人を計画者として初期状態で登録する(?string $history): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        if ($history !== null) {
            $this->createPlan($history === 'other' ? $owner : $user, $book,
                $history === 'other' ? ReadingPlanStatus::InProgress : ReadingPlanStatus::from($history));
        }
        $this->actingAs($user, 'web')->post(route('reading-plans.store'), [
            'book_id' => $book->id, 'target_date' => '2026-12-03',
            'user_id' => $owner->id, 'status' => 'completed', 'id' => 2147483647,
            'completed_at' => '2026-12-01 00:00:00', 'expired_at' => '2026-12-01 00:00:00',
            'active_slot' => null, 'created_at' => '2000-01-01 00:00:00',
        ])->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を登録しました。');

        $row = DB::table('reading_plans')->orderByDesc('id')->first();
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame($book->id, $row->book_id);
        $this->assertSame('in_progress', $row->status);
        $this->assertSame('2026-12-03', $row->target_date);
        $this->assertNull($row->completed_at);
        $this->assertNull($row->expired_at);
        $this->assertSame(1, (int) $row->active_slot);
        $this->assertSame('2026-12-03 12:34:56', $row->created_at);
        $this->assertNotSame(2147483647, $row->id);
        $this->assertDatabaseCount('reading_plans', $history === null ? 1 : 2);
    }

    public static function historyProvider(): array
    {
        return [[null], ['completed'], ['expired'], ['other']];
    }

    #[DataProvider('editableStatusProvider')]
    public function test_編集画面は書籍を先読みして提供_bladeへ渡す(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: $status);
        $response = $this->actingAs($user, 'web')->get(route('reading-plans.edit', $plan))
            ->assertOk()->assertViewIs('reading-plans.edit')->assertSeeText($plan->book->title);

        $this->assertSame($plan->id, $response->viewData('readingPlan')->id);
        $this->assertTrue($response->viewData('readingPlan')->relationLoaded('book'));
        $response->assertSee('value="2026-12-10"', false);
    }

    #[DataProvider('editableStatusProvider')]
    public function test_期日だけを更新し期限切れの場合は再開する(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: $status);
        $expected = (array) DB::table('reading_plans')->find($plan->id);
        $other = $this->createPlan(User::factory()->create());
        $this->actingAs($user, 'web')->put(route('reading-plans.update', $plan), [
            'target_date' => '2026-12-03', 'user_id' => $other->user_id, 'book_id' => $other->book_id,
            'status' => 'completed', 'completed_at' => '2026-12-01 00:00:00',
            'expired_at' => '2026-12-01 00:00:00', 'active_slot' => null,
            'created_at' => '2000-01-01 00:00:00',
        ])->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を更新しました。');

        $expected['target_date'] = '2026-12-03';
        $expected['status'] = 'in_progress';
        $expected['expired_at'] = null;
        $expected['active_slot'] = 1;
        $this->assertSame($expected, (array) DB::table('reading_plans')->find($plan->id));
    }

    public static function editableStatusProvider(): array
    {
        return [[ReadingPlanStatus::InProgress], [ReadingPlanStatus::Expired]];
    }

    #[DataProvider('completionDateProvider')]
    public function test_自動失効前は期日超過でも実際の操作日時で読了する(string $targetDate): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, date: $targetDate);
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 15, 30, 45, 'UTC'));
        $this->actingAs($user, 'web')->post(route('reading-plans.complete', $plan), [
            'status' => 'expired', 'completed_at' => '2000-01-01 00:00:00',
        ])->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を完了しました。');

        $row = DB::table('reading_plans')->find($plan->id);
        $this->assertSame('completed', $row->status);
        $this->assertSame('2026-12-03 15:30:45', $row->completed_at);
        $this->assertNull($row->active_slot);
        $this->assertSame('2026-12-04 00:30:45', $plan->fresh()->completed_at->format('Y-m-d H:i:s'));
    }

    public static function completionDateProvider(): array
    {
        return [['2026-12-01'], ['2026-12-10']];
    }

    #[DataProvider('allStatusProvider')]
    public function test_全状態を削除でき通知と無関係な計画を保持する(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: $status);
        $other = $this->createPlan(User::factory()->create());
        foreach ([$plan, $other] as $target) {
            $target->user->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'Tests\\Fixtures\\ReadingPlanReminder',
                'data' => ['timing' => 'on_due_date', 'title' => '保持する通知', 'body' => '発行時の本文',
                    'reading_plan_id' => $target->id, 'book_id' => $target->book_id, 'book_title' => $target->book->title],
            ]);
        }
        $before = $this->snapshot();
        $this->actingAs($user, 'web')->delete(route('reading-plans.destroy', $plan))
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を削除しました。');

        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
        $after = $this->snapshot();
        $this->assertSame($before['books'], $after['books']);
        $this->assertSame($before['notifications'], $after['notifications']);
        $this->assertSame(array_values(array_filter($before['reading_plans'], fn (array $row): bool => $row['id'] === $other->id)), $after['reading_plans']);
    }

    public static function allStatusProvider(): array
    {
        return [[ReadingPlanStatus::InProgress], [ReadingPlanStatus::Completed], [ReadingPlanStatus::Expired]];
    }

    public function test_計画件数が増えても書籍取得の_selectは一回である(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        foreach ([1, 4] as $additional) {
            for ($i = 0; $i < $additional; $i++) {
                $this->createPlan($user);
            }
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $response = $this->get(route('reading-plans.index'))->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $bookSelects = array_filter($queries, fn (array $query): bool => preg_match('/^select .* from `books` /i', $query['query']) === 1);
            $this->assertCount(1, $bookSelects);
            $this->assertCount($additional === 1 ? 1 : 5, $response->viewData('readingPlans'));
        }
    }
}
