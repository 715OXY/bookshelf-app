<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class ReadingPlanHttpTestCase extends TestCase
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
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 12, 34, 56, 'UTC'));
        $this->withoutVite();
        config(['app.debug' => false]);
    }

    protected function tearDown(): void
    {
        try {
            $this->travelBack();
        } finally {
            parent::tearDown();
        }
    }

    protected function createPlan(
        User $user,
        ?Book $book = null,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress,
        string $date = '2026-12-10'
    ): ReadingPlan {
        $book ??= Book::factory()->for($user)->create();
        $plan = new ReadingPlan(['book_id' => $book->id, 'target_date' => $date]);
        $plan->user()->associate($user);
        $plan->status = $status;
        $plan->completed_at = $status === ReadingPlanStatus::Completed ? '2026-12-02 01:00:00' : null;
        $plan->expired_at = $status === ReadingPlanStatus::Expired ? '2026-12-02 11:00:00' : null;
        $plan->save();

        return $plan;
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    protected function snapshot(): array
    {
        $rows = [];
        foreach (['books', 'reading_plans', 'notifications'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }

    /** @param array<string, mixed> $payload */
    protected function writePlan(string $operation, ReadingPlan $plan, array $payload = []): TestResponse
    {
        return match ($operation) {
            'store' => $this->post(route('reading-plans.store'), $payload),
            'update' => $this->put(route('reading-plans.update', $plan), $payload),
            'complete' => $this->post(route('reading-plans.complete', $plan), $payload),
            'destroy' => $this->delete(route('reading-plans.destroy', $plan), $payload),
        };
    }

    /**
     * 既存CRUDテストと同様にモデルイベントで保存直前の変化を再現し、必ず復元する。
     */
    protected function withPlanEvent(string $event, Closure $listener, Closure $operation): mixed
    {
        $original = ReadingPlan::getEventDispatcher();
        $this->assertNotNull($original);
        $dispatcher = clone $original;
        $dispatcher->listen('eloquent.'.$event.': '.ReadingPlan::class, $listener);
        ReadingPlan::setEventDispatcher($dispatcher);

        try {
            return $operation();
        } finally {
            ReadingPlan::setEventDispatcher($original);
        }
    }
}
