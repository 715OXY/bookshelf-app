<?php

namespace App\Services;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Notifications\ReadingPlanReminder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ReadingPlanReminderService
{
    /**
     * 基準日はコマンド開始時に確定する。失効は先に確定し、通知失敗時にも保持する。
     */
    public function send(CarbonImmutable $today): void
    {
        $date = $today->setTimezone('Asia/Tokyo')->toDateString();
        $before = $today->setTimezone('Asia/Tokyo')->addDays(3)->toDateString();
        $after = $today->setTimezone('Asia/Tokyo')->subDays(3)->toDateString();

        ReadingPlan::query()->select('id')->dueForExpiration($today)
            ->chunkById(200, function ($plans) use ($date): void {
                foreach ($plans as $candidate) {
                    DB::transaction(function () use ($candidate, $date): void {
                        $plan = ReadingPlan::query()->lockForUpdate()->find($candidate->id);
                        if ($plan === null || $plan->status !== ReadingPlanStatus::InProgress
                            || $plan->getRawOriginal('target_date') >= $date) {
                            return;
                        }

                        $plan->status = ReadingPlanStatus::Expired;
                        $plan->expired_at ??= CarbonImmutable::now('UTC');
                        $plan->save();
                    });
                }
            });

        ReadingPlan::query()->select('id')
            ->where(function (Builder $query) use ($date, $before, $after): void {
                $query->where(function (Builder $query) use ($date, $before): void {
                    $query->inStatus(ReadingPlanStatus::InProgress)->whereIn('target_date', [$before, $date]);
                })->orWhere(function (Builder $query) use ($after): void {
                    $query->inStatus(ReadingPlanStatus::Expired)->where('target_date', $after);
                });
            })->chunkById(200, function ($plans) use ($date, $before, $after): void {
                foreach ($plans as $candidate) {
                    $this->notifyPlan($candidate->id, $date, $before, $after);
                }
            });
    }

    private function notifyPlan(int $id, string $date, string $before, string $after): void
    {
        DB::transaction(function () use ($id, $date, $before, $after): void {
            $plan = ReadingPlan::query()->lockForUpdate()->find($id);
            if ($plan === null) {
                return;
            }

            $targetDate = $plan->getRawOriginal('target_date');
            $timing = match (true) {
                $plan->status === ReadingPlanStatus::InProgress && $targetDate === $before => 'three_days_before',
                $plan->status === ReadingPlanStatus::InProgress && $targetDate === $date => 'on_due_date',
                $plan->status === ReadingPlanStatus::Expired && $targetDate === $after => 'three_days_after',
                default => null,
            };
            if ($timing === null) {
                return;
            }

            // 関連キャッシュやロック前のスナップショットを使わず、現在の通知先・書名を取得する。
            $user = $plan->user()->sharedLock()->first();
            $book = $plan->book()->sharedLock()->first();
            if ($user === null || $book === null) {
                return;
            }

            // REPEATABLE READでも過去のスナップショットに依存しないよう、重複確認もlocking readにする。
            $sent = DatabaseNotification::query()
                ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->getKey())
                ->where('type', ReadingPlanReminder::class)
                ->where('data->reading_plan_id', $plan->id)->where('data->target_date', $targetDate)
                ->where('data->timing', $timing)->lockForUpdate()->first(['id']);
            if ($sent !== null) {
                return;
            }

            Notification::send($user, new ReadingPlanReminder(
                $plan->id, $book->id, $book->title, $targetDate, $timing
            ));
        });
    }
}
