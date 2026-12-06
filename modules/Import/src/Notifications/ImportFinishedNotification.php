<?php

declare(strict_types=1);

namespace FountainTrade\Import\Notifications;

use Illuminate\Notifications\Notification;

final class ImportFinishedNotification extends Notification
{
    public function __construct(
        private readonly int $runId,
        private readonly string $status,
        string $locale,
    ) {
        $this->locale($locale);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, body: string, run_id: int, status: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('import::notifications.finished.title', [], $this->locale),
            'body' => match ($this->status) {
                'completed' => __('import::notifications.finished.completed', [], $this->locale),
                'completed_with_errors' => __('import::notifications.finished.completed_with_errors', [], $this->locale),
                'cancelled' => __('import::notifications.finished.cancelled', [], $this->locale),
                'reverted' => __('import::notifications.finished.reverted', [], $this->locale),
                'partially_reverted' => __('import::notifications.finished.partially_reverted', [], $this->locale),
                default => __('import::notifications.finished.failed', [], $this->locale),
            },
            'run_id' => $this->runId,
            'status' => $this->status,
        ];
    }
}
