<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Notifications;

use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class BillingNotice extends Notification
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const array KEYS = [
        'trial_started' => ['billing::notifications.trial_started.title', 'billing::notifications.trial_started.body'],
        'trial_ending' => ['billing::notifications.trial_ending.title', 'billing::notifications.trial_ending.body'],
        'trial_expired' => ['billing::notifications.trial_expired.title', 'billing::notifications.trial_expired.body'],
        'comped_ending' => ['billing::notifications.comped_ending.title', 'billing::notifications.comped_ending.body'],
        'comped_expired' => ['billing::notifications.comped_expired.title', 'billing::notifications.comped_expired.body'],
        'grace_started' => ['billing::notifications.grace_started.title', 'billing::notifications.grace_started.body'],
        'grace_reminder' => ['billing::notifications.grace_reminder.title', 'billing::notifications.grace_reminder.body'],
        'grace_expired' => ['billing::notifications.grace_expired.title', 'billing::notifications.grace_expired.body'],
        'suspended' => ['billing::notifications.suspended.title', 'billing::notifications.suspended.body'],
        'reactivated' => ['billing::notifications.reactivated.title', 'billing::notifications.reactivated.body'],
        'payment_recovered' => ['billing::notifications.payment_recovered.title', 'billing::notifications.payment_recovered.body'],
        'price_change' => ['billing::notifications.price_change.title', 'billing::notifications.price_change.body'],
    ];

    private const array MAIL_KINDS = ['price_change'];

    /**
     * @param  array<string, string|Closure(string): string>  $replace
     */
    public function __construct(
        private readonly string $kind,
        private readonly array $replace = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return in_array($this->kind, self::MAIL_KINDS, true) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$title, $body] = self::KEYS[$this->kind];

        return (new MailMessage)
            ->subject(__($title, $this->replacements()))
            ->line(__($body, $this->replacements()))
            ->action(__('billing::notifications.mail.action'), url('/app/billing'));
    }

    /**
     * @return array{title: string, body: string, kind: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = self::KEYS[$this->kind];

        return [
            'title' => __($title, $this->replacements()),
            'body' => __($body, $this->replacements()),
            'kind' => $this->kind,
            'url' => '/app/billing',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function replacements(): array
    {
        $locale = app()->getLocale();

        return array_map(static fn (string|Closure $value): string => $value instanceof Closure ? $value($locale) : $value, $this->replace);
    }
}
