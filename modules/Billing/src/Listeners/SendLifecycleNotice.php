<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Listeners;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Notifications\NoticeSender;

final readonly class SendLifecycleNotice
{
    private const array KINDS = [
        'billing.trial.started' => 'trial_started',
        'billing.trial.expired' => 'trial_expired',
        'billing.comped.expired' => 'comped_expired',
        'billing.payment.failed' => 'grace_started',
        'billing.payment.recovered' => 'payment_recovered',
        'billing.grace.expired' => 'grace_expired',
        'billing.subscription.suspended' => 'suspended',
        'billing.subscription.reactivated' => 'reactivated',
    ];

    public function __construct(private NoticeSender $notices) {}

    public function handle(SubscriptionLifecycleEvent $event): void
    {
        $kind = self::KINDS[$event->action] ?? null;

        if ($kind === null) {
            return;
        }

        $this->notices->send($event->tenantId, $kind, $this->replacements($event));
    }

    /**
     * @return array<string, string>
     */
    private function replacements(SubscriptionLifecycleEvent $event): array
    {
        $date = $event->details['trial_ends_at'] ?? $event->details['grace_ends_at'] ?? null;

        return is_string($date) ? ['date' => CarbonImmutable::parse($date)->toDateString()] : [];
    }
}
