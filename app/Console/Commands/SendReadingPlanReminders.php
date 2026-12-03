<?php

namespace App\Console\Commands;

use App\Services\ReadingPlanReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendReadingPlanReminders extends Command
{
    protected $signature = 'reading-plans:send-reminders';

    protected $description = '読書計画を自動失効し、当日の対象へリマインダー通知を保存する';

    public function handle(ReadingPlanReminderService $service): int
    {
        $today = CarbonImmutable::now('Asia/Tokyo')->startOfDay();
        $service->send($today);
        $this->info('読書計画のリマインダー処理が完了しました。');

        return self::SUCCESS;
    }
}
