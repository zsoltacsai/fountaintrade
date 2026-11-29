<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use Illuminate\Notifications\Notification;

final class TenantWelcomeNotification extends Notification
{
    public function __construct(private readonly string $tenantName) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, body: string, tenant: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('core::notifications.welcome.title'),
            'body' => __('core::notifications.welcome.body', ['tenant' => $this->tenantName]),
            'tenant' => $this->tenantName,
        ];
    }
}
