<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReadingPlanReminderScheduleTest extends TestCase
{
    protected function tearDown(): void
    {
        try {
            $this->travelBack();
        } finally {
            parent::tearDown();
        }
    }

    #[DataProvider('scheduleTimeProvider')]
    public function test_日本時間20時の日次登録が一件だけあり前後では起動対象とならない(string $utc, bool $due): void
    {
        $this->travelTo(new CarbonImmutable($utc, 'UTC'));
        $events = array_values(array_filter(app(Schedule::class)->events(),
            fn ($event): bool => str_contains($event->command ?? '', 'reading-plans:send-reminders')));

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertSame('0 20 * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame($due, $event->isDue($this->app));
        $this->assertSame('UTC', config('app.timezone'));
    }

    public static function scheduleTimeProvider(): array
    {
        return [
            ['2026-12-03 10:59:00', false],
            ['2026-12-03 11:00:00', true],
            ['2026-12-03 11:01:00', false],
            ['2026-12-03 20:00:00', false],
        ];
    }
}
