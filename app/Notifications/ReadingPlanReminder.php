<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class ReadingPlanReminder extends Notification
{
    public function __construct(
        private readonly int $readingPlanId,
        private readonly int $bookId,
        private readonly string $bookTitle,
        private readonly string $targetDate,
        private readonly string $timing
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{timing: string, title: string, body: string, reading_plan_id: int, book_id: int, book_title: string, target_date: string} */
    public function toDatabase(object $notifiable): array
    {
        $title = match ($this->timing) {
            'three_days_before' => '読書計画の期日まであと3日です',
            'on_due_date' => '読書計画の期日当日です',
            'three_days_after' => '読書計画の期日から3日が経過しました',
        };
        $body = '『'.$this->bookTitle.'』の読書計画の期日は'.$this->targetDate.'です。';
        if ($this->timing === 'three_days_after') {
            $body .= '読書計画の見直しをご検討ください。';
        }

        return [
            'timing' => $this->timing,
            'title' => $title,
            'body' => $body,
            'reading_plan_id' => $this->readingPlanId,
            'book_id' => $this->bookId,
            'book_title' => $this->bookTitle,
            'target_date' => $this->targetDate,
        ];
    }
}
