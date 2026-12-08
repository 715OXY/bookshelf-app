<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ReadingPlanValidationTest extends ReadingPlanHttpTestCase
{
    #[DataProvider('invalidBookProvider')]
    public function test_書籍の不正入力を日本語で拒否しフォームを再表示する(mixed $value, string $message, string $expectedOldInput): void
    {
        $user = User::factory()->create();
        Book::factory()->create();
        $before = $this->snapshot();
        $this->actingAs($user, 'web')->post(route('reading-plans.store'), [
            'book_id' => $value, 'target_date' => '2026-12-10',
        ])->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors(['book_id' => $message])->assertSessionMissing('success');

        $this->assertSame($before, $this->snapshot());
        // 旧入力は再表示GETの終了時に破棄されるため、GET前に値と型を確認する。
        $this->assertSame($expectedOldInput, session()->getOldInput('book_id'));
        $this->get(route('reading-plans.create'))->assertOk()->assertSeeText($message);
    }

    public static function invalidBookProvider(): array
    {
        return [
            [null, '書籍を選択してください。', ''], ['', '書籍を選択してください。', ''], [[], '書籍を選択してください。', ''],
            [['1'], '書籍は整数で指定してください。', ''], [[['1']], '書籍は整数で指定してください。', ''],
            ['abc', '書籍は整数で指定してください。', 'abc'], [1.5, '書籍は整数で指定してください。', ''],
            [1.0, '書籍は整数で指定してください。', ''],
            [true, '書籍は整数で指定してください。', ''], [false, '書籍は整数で指定してください。', ''],
            [0, '選択された書籍が存在しません。', '0'], [2147483647, '選択された書籍が存在しません。', '2147483647'],
        ];
    }

    #[DataProvider('invalidDateProvider')]
    public function test_期日の不正入力を拒否して保存値を保持しフォームを再表示する(string $operation, mixed $value, string $message, string $expectedOldInput): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $before = $this->snapshot();
        $form = $operation === 'store' ? route('reading-plans.create') : route('reading-plans.edit', $plan);
        $this->actingAs($user, 'web');
        $this->writePlan($operation, $plan, ['book_id' => $plan->book_id, 'target_date' => $value])
            ->assertRedirect($form)->assertSessionHasErrors(['target_date' => $message])->assertSessionMissing('success');

        $this->assertSame($before, $this->snapshot());
        $this->assertSame($expectedOldInput, session()->getOldInput('target_date'));
        $this->get($form)->assertOk()->assertSeeText($message);
    }

    public static function invalidDateProvider(): array
    {
        $cases = [];
        foreach (['store', 'update'] as $operation) {
            foreach ([
                [null, '期日は必須です。', ''], ['', '期日は必須です。', ''],
                [['invalid'], '期日は有効な日付を入力してください。', ''],
                [[['invalid']], '期日は有効な日付を入力してください。', ''],
                ['2026/12/03', '期日は有効な日付を入力してください。', '2026/12/03'],
                ['2026-02-30', '期日は有効な日付を入力してください。', '2026-02-30'],
                ['2025-02-29', '期日は有効な日付を入力してください。', '2025-02-29'],
                ['2026-12-03 00:00:00', '期日は有効な日付を入力してください。', '2026-12-03 00:00:00'],
                [20261203, '期日は有効な日付を入力してください。', '20261203'],
                ['0000-00-00', '期日は有効な日付を入力してください。', '0000-00-00'],
                ['2026-12-02', '期日は今日以降の日付を指定してください。', '2026-12-02'],
            ] as [$value, $message, $expectedOldInput]) {
                $cases[] = [$operation, $value, $message, $expectedOldInput];
            }
        }

        return $cases;
    }

    #[DataProvider('missingInputProvider')]
    public function test_必須キーの省略を拒否して保存値を保持する(string $operation): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $before = $this->snapshot();
        $errors = ['target_date' => '期日は必須です。'];
        if ($operation === 'store') {
            $errors['book_id'] = '書籍を選択してください。';
        }
        $form = $operation === 'store' ? route('reading-plans.create') : route('reading-plans.edit', $plan);

        $this->actingAs($user, 'web');
        $this->writePlan($operation, $plan)->assertRedirect($form)
            ->assertSessionHasErrors($errors)->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    public static function missingInputProvider(): array
    {
        return [['store'], ['update']];
    }

    public function test_登録時の本人の進行中重複を拒否する(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user);
        $before = $this->snapshot();
        $message = 'この書籍は既に進行中の読書計画が存在します。';
        $this->actingAs($user, 'web')->post(route('reading-plans.store'), [
            'book_id' => $plan->book_id, 'target_date' => '2026-12-10',
        ])->assertRedirect(route('reading-plans.create'))->assertSessionHasErrors(['book_id' => $message]);

        $this->assertSame($before, $this->snapshot());
        $this->get(route('reading-plans.create'))->assertOk()->assertSeeText($message);
    }

    public function test_再開時の重複は期日エラーとして拒否し状態も失効日時も保持する(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $this->createPlan($user, $plan->book);
        $before = $this->snapshot();
        $message = 'この書籍には既に進行中の読書計画があるため、期日を変更できません。';
        $this->actingAs($user, 'web')->put(route('reading-plans.update', $plan), ['target_date' => '2026-12-20'])
            ->assertRedirect(route('reading-plans.edit', $plan))->assertSessionHasErrors(['target_date' => $message]);

        $this->assertSame($before, $this->snapshot());
        $this->get(route('reading-plans.edit', $plan))->assertOk()->assertSeeText($message);
    }

    #[DataProvider('boundaryProvider')]
    public function test_日本時間の日付境界と業務上の期日上限なしを守る(string $operation, string $now, string $date, bool $allowed): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $this->travelTo(new CarbonImmutable($now, 'UTC'));
        $before = $this->snapshot();
        $this->actingAs($user, 'web');
        $response = $this->writePlan($operation, $plan, ['book_id' => $plan->book_id, 'target_date' => $date]);

        if ($allowed) {
            $response->assertRedirect(route('reading-plans.index'))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('reading_plans', ['user_id' => $user->id, 'book_id' => $plan->book_id,
                'status' => 'in_progress', 'target_date' => $date]);
        } else {
            $response->assertSessionHasErrors(['target_date' => '期日は今日以降の日付を指定してください。']);
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function boundaryProvider(): array
    {
        $cases = [];
        foreach (['store', 'update'] as $operation) {
            foreach ([
                ['2026-12-03 14:59:59', '2026-12-03', true],
                ['2026-12-03 15:00:00', '2026-12-03', false],
                ['2026-12-03 15:00:00', '2026-12-04', true],
                ['2026-12-03 15:00:00', '9999-12-31', true],
            ] as [$now, $date, $allowed]) {
                $cases[] = [$operation, $now, $date, $allowed];
            }
        }

        return $cases;
    }

    #[DataProvider('queryGuardProvider')]
    public function test_不正な型や形式の後で不要な照会を行わない(array $invalid, string $forbiddenTable): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user, 'web');
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->post(route('reading-plans.store'), array_replace([
                'book_id' => $book->id, 'target_date' => '2026-12-10',
            ], $invalid))->assertSessionHasErrors();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame([], array_values(array_filter($queries,
            fn (array $query): bool => str_contains($query['query'], 'from `'.$forbiddenTable.'`'))));
    }

    public static function queryGuardProvider(): array
    {
        return [
            [['book_id' => ['invalid']], 'books'],
            [['book_id' => true], 'books'],
            [['book_id' => false], 'books'],
            [['book_id' => 1.0], 'books'],
            [['target_date' => ['invalid']], 'reading_plans'],
        ];
    }
}
