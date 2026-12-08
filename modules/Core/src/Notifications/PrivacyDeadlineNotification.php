<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use Illuminate\Notifications\Notification;

final class PrivacyDeadlineNotification extends Notification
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
            'due_soon' => [
                __('core::notifications.privacy_deadline.due_soon.title'),
                __('core::notifications.privacy_deadline.due_soon.body', $this->replace),
            ],
            default => [
                __('core::notifications.privacy_deadline.overdue.title'),
                __('core::notifications.privacy_deadline.overdue.body', $this->replace),
            ],
        };

        return ['title' => $title, 'body' => $body, 'event' => $this->event];
    }
}
