<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use Illuminate\Notifications\Notification;

final class TenantLifecycleNotification extends Notification
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(
        private readonly string $event,
        private readonly array $replace = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, body: string, event: string}
     */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = match ($this->event) {
            'export_ready' => [
                __('core::notifications.lifecycle.export_ready.title'),
                __('core::notifications.lifecycle.export_ready.body', $this->replace),
            ],
            'deletion_scheduled' => [
                __('core::notifications.lifecycle.deletion_scheduled.title'),
                __('core::notifications.lifecycle.deletion_scheduled.body', $this->replace),
            ],
            default => [
                __('core::notifications.lifecycle.deletion_cancelled.title'),
                __('core::notifications.lifecycle.deletion_cancelled.body', $this->replace),
            ],
        };

        return ['title' => $title, 'body' => $body, 'event' => $this->event];
    }
}
