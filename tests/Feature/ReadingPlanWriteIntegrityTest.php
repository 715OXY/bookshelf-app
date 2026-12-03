<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class ReadingPlanWriteIntegrityTest extends ReadingPlanHttpTestCase
{
    #[DataProvider('validationOperationProvider')]
    public function test_事前確認後の実_unique違反を対応する日本語入力エラーへ変換する(string $operation): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $before = $this->snapshot();
        $injected = false;
        $this->actingAs($user, 'web');
        $response = $this->withPlanEvent($operation === 'store' ? 'creating' : 'updating',
            function (ReadingPlan $target) use (&$injected): void {
                $injected = true;
                DB::table('reading_plans')->insert([
                    'user_id' => $target->user_id, 'book_id' => $target->book_id,
                    'target_date' => '2026-12-20', 'status' => 'in_progress',
                ]);
            }, fn () => $this->writePlan($operation, $plan, ['book_id' => $plan->book_id, 'target_date' => '2026-12-20']));

        $this->assertTrue($injected);
        $field = $operation === 'store' ? 'book_id' : 'target_date';
        $message = $operation === 'store'
            ? 'この書籍には既に進行中の読書計画があります。'
            : 'この書籍には既に進行中の読書計画があるため、期日を変更できません。';
        $form = $operation === 'store' ? route('reading-plans.create') : route('reading-plans.edit', $plan);
        $response->assertRedirect($form)->assertSessionHasErrors([$field => $message])->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
        $this->get($form)->assertOk()->assertSeeText($message);
    }

    public static function validationOperationProvider(): array
    {
        return [['store'], ['update']];
    }

    #[DataProvider('unrelatedExceptionProvider')]
    public function test_指定_unique以外の_db例外を入力エラーに変換しない(string $operation, string $state, int $number, string $key): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: ReadingPlanStatus::Expired);
        $before = $this->snapshot();
        $this->actingAs($user, 'web');
        $this->withPlanEvent($operation === 'store' ? 'creating' : 'updating',
            function () use ($state, $number, $key): void {
                $previous = new PDOException("Duplicate entry 'fixture' for key 'reading_plans.".$key."'");
                $previous->errorInfo = [$state, $number, $previous->getMessage()];
                throw new QueryException('mysql', 'injected write failure', [], $previous);
            }, fn () => $this->writePlan($operation, $plan, ['book_id' => $plan->book_id, 'target_date' => '2026-12-20']))
            ->assertStatus(500)->assertSessionHasNoErrors()->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    public static function unrelatedExceptionProvider(): array
    {
        $cases = [];
        foreach (['store', 'update'] as $operation) {
            foreach ([
                ['23000', 1062, 'other_unique'],
                ['23000', 1062, 'reading_plans_active_unique_shadow'],
                ['23000', 1452, 'reading_plans_active_unique'],
                ['HY000', 1062, 'reading_plans_active_unique'],
            ] as [$state, $number, $key]) {
                $cases[] = [$operation, $state, $number, $key];
            }
        }

        return $cases;
    }

    #[DataProvider('writeOperationProvider')]
    public function test_書込後の障害では部分更新を残さない(string $operation, string $prefix): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, status: in_array($operation, ['store', 'update'], true)
            ? ReadingPlanStatus::Expired : ReadingPlanStatus::InProgress);
        $before = $this->snapshot();
        $this->actingAs($user, 'web');
        $connection = DB::connection();
        $original = $connection->getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $injected = false;
        $dispatcher->listen(QueryExecuted::class, function (QueryExecuted $event) use ($prefix, &$injected): void {
            if (! $injected && str_starts_with(strtolower(str_replace('`', '', $event->sql)), $prefix)) {
                $injected = true;
                throw new RuntimeException('issue92-write-rollback');
            }
        });
        $connection->setEventDispatcher($dispatcher);
        try {
            $response = $this->writePlan($operation, $plan, ['book_id' => $plan->book_id, 'target_date' => '2026-12-20']);
        } finally {
            $connection->setEventDispatcher($original);
        }

        $this->assertTrue($injected);
        $response->assertStatus(500)->assertHeaderMissing('Location')->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    public static function writeOperationProvider(): array
    {
        return [
            ['store', 'insert into reading_plans '], ['update', 'update reading_plans '],
            ['complete', 'update reading_plans '], ['destroy', 'delete from reading_plans '],
        ];
    }

    #[DataProvider('validationOperationProvider')]
    public function test_ルート解決後の状態変化を保存時点で再確認する(string $operation): void
    {
        // storeの代わりに読了を検証し、updateと読了の二経路で古い状態の利用を防ぐ。
        $operation = $operation === 'store' ? 'complete' : 'update';
        $user = User::factory()->create();
        $plan = $this->createPlan($user);
        $changed = false;
        $newStatus = $operation === 'update' ? 'completed' : 'expired';
        $this->actingAs($user, 'web');
        $this->withPlanEvent('retrieved', function (ReadingPlan $target) use ($plan, $newStatus, &$changed): void {
            if (! $changed && $target->id === $plan->id) {
                $changed = true;
                DB::table('reading_plans')->where('id', $plan->id)->update(['status' => $newStatus]);
            }
        }, fn () => $this->writePlan($operation, $plan, ['target_date' => '2026-12-20']))->assertForbidden();

        $this->assertTrue($changed);
        $this->assertDatabaseHas('reading_plans', ['id' => $plan->id, 'status' => $newStatus,
            'target_date' => '2026-12-10', 'completed_at' => null]);
    }
}
