<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use Illuminate\Notifications\Notification;

final class TenantLifecycleNotification extends Notification
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(
        private readonly string $event,
        private readonly array $replace = [],
        ?string $locale = null,
        private readonly ?CarbonImmutable $date = null,
    ) {
        if ($locale !== null) {
            $this->locale($locale);
        }
    }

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
        $replace = $this->replace;

        if ($this->date !== null) {
            $replace['date'] = app(IntlFormatter::class)->formatDate($this->date, $this->locale);
        }

        [$title, $body] = match ($this->event) {
            'export_ready' => [
                __('core::notifications.lifecycle.export_ready.title', [], $this->locale),
                __('core::notifications.lifecycle.export_ready.body', $replace, $this->locale),
            ],
            'deletion_scheduled' => [
                __('core::notifications.lifecycle.deletion_scheduled.title', [], $this->locale),
                __('core::notifications.lifecycle.deletion_scheduled.body', $replace, $this->locale),
            ],
            default => [
                __('core::notifications.lifecycle.deletion_cancelled.title', [], $this->locale),
                __('core::notifications.lifecycle.deletion_cancelled.body', $replace, $this->locale),
            ],
        };

        return ['title' => $title, 'body' => $body, 'event' => $this->event];
    }
}
