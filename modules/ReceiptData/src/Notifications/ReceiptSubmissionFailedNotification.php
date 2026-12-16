<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Notifications;

use Illuminate\Notifications\Notification;

final class ReceiptSubmissionFailedNotification extends Notification
{
    public function __construct(
        private readonly string $date,
        private readonly string $status,
        private readonly string $code,
        private readonly string $environment,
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
        return [
            'title' => __('receipt-data::receipt.notifications.submission_failed.title'),
            'body' => __('receipt-data::receipt.notifications.submission_failed.body', [
                'date' => $this->date,
                'status' => $this->statusLabel(),
                'code' => $this->code,
                'environment' => $this->environment,
            ]),
            'kind' => 'receipt_data.submission.'.$this->status,
            'url' => '/app/receipt-data/settings',
            'applicable_date' => $this->date,
        ];
    }

    private function statusLabel(): string
    {
        return match ($this->status) {
            'rejected' => __('receipt-data::receipt.notifications.submission_failed.status.rejected'),
            'conflict' => __('receipt-data::receipt.notifications.submission_failed.status.conflict'),
            default => __('receipt-data::receipt.notifications.submission_failed.status.failed'),
        };
    }
}
