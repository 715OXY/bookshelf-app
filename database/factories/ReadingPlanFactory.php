<?php

namespace Database\Factories;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReadingPlan>
 */
class ReadingPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $today = Carbon::today('Asia/Tokyo')->toImmutable();

        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'target_date' => $today->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
            'completed_at' => null,
            'expired_at' => null,
        ];
    }

    /**
     * 過去の期日と読了日時を持つ、再現可能な完了計画を生成する。
     */
    public function completed(): static
    {
        return $this->state(function (array $attributes): array {
            $today = Carbon::today('Asia/Tokyo')->toImmutable();

            return [
                'target_date' => $today->subDays(10)->toDateString(),
                'status' => ReadingPlanStatus::Completed,
                'completed_at' => $today->subDays(5),
                'expired_at' => null,
            ];
        });
    }
}
