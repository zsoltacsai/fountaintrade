<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Notifications;

use Illuminate\Notifications\Notification;

final class ReceiptCorrectionNeededNotification extends Notification
{
    public function __construct(
        private readonly string $date,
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
            'title' => __('receipt-data::receipt.notifications.correction_needed.title'),
            'body' => __('receipt-data::receipt.notifications.correction_needed.body', [
                'date' => $this->date,
                'environment' => $this->environment,
            ]),
            'kind' => 'receipt_data.submission.needs_correction',
            'url' => '/app/receipt-data/settings',
            'applicable_date' => $this->date,
        ];
    }
}
