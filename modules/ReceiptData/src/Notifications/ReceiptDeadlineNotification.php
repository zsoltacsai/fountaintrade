<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Notifications;

use Illuminate\Notifications\Notification;

final class ReceiptDeadlineNotification extends Notification
{
    public function __construct(
        private readonly string $date,
        private readonly string $deadline,
        private readonly string $level,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, body: string, kind: string, url: string, applicable_date: string}
     */
    public function toArray(object $notifiable): array
    {
        $overdue = $this->level === 'overdue';
        $replace = ['date' => $this->date, 'deadline' => $this->deadline];

        return [
            'title' => $overdue
                ? __('receipt-data::receipt.notifications.deadline.overdue.title')
                : __('receipt-data::receipt.notifications.deadline.due_soon.title'),
            'body' => $overdue
                ? __('receipt-data::receipt.notifications.deadline.overdue.body', $replace)
                : __('receipt-data::receipt.notifications.deadline.due_soon.body', $replace),
            'kind' => $overdue ? 'receipt_data.deadline.overdue' : 'receipt_data.deadline.due_soon',
            'url' => '/app/receipt-data/settings',
            'applicable_date' => $this->date,
        ];
    }
}
