<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Notifications;

use Illuminate\Notifications\Notification;

final class ChannelsNotice extends Notification
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const array KEYS = [
        'webhook_signature_failed' => ['channels::channels.notifications.webhook_signature_failed.title', 'channels::channels.notifications.webhook_signature_failed.body'],
        'webhook_registration_failed' => ['channels::channels.notifications.webhook_registration_failed.title', 'channels::channels.notifications.webhook_registration_failed.body'],
        'webhook_rotation_failed' => ['channels::channels.notifications.webhook_rotation_failed.title', 'channels::channels.notifications.webhook_rotation_failed.body'],
        'order_changed_after_approval' => ['channels::channels.notifications.order_changed_after_approval.title', 'channels::channels.notifications.order_changed_after_approval.body'],
        'connection_auth_failed' => ['channels::channels.notifications.connection_auth_failed.title', 'channels::channels.notifications.connection_auth_failed.body'],
        'connection_degraded' => ['channels::channels.notifications.connection_degraded.title', 'channels::channels.notifications.connection_degraded.body'],
        'reconcile_halted' => ['channels::channels.notifications.reconcile_halted.title', 'channels::channels.notifications.reconcile_halted.body'],
        'outbound_failed_items' => ['channels::channels.notifications.outbound_failed_items.title', 'channels::channels.notifications.outbound_failed_items.body'],
    ];

    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(
        private readonly string $kind,
        private readonly int $connectionId,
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
     * @return array{title: string, body: string, kind: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = self::KEYS[$this->kind];

        return [
            'title' => __($title, $this->replace),
            'body' => __($body, $this->replace),
            'kind' => $this->kind,
            'url' => '/app/channels/connections/'.$this->connectionId,
        ];
    }
}
