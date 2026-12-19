<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Billing\Models\Subscription;
use Illuminate\Contracts\Events\Dispatcher;

final readonly class PriceChangeAudit
{
    public function __construct(private Dispatcher $events) {}

    public function record(string $action, Subscription $subscription, PriceChangeNotice $notice, string $source, ?int $actorId, ?string $reason): void
    {
        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: $action,
            tenantId: $subscription->tenant_id,
            subscriptionId: $subscription->public_id,
            previousStatus: $subscription->status->value,
            status: $subscription->status->value,
            source: $source,
            actorId: $actorId,
            reason: $reason,
            occurredAt: CarbonImmutable::now(),
            details: [
                'notice_id' => $notice->id,
                'price_version' => $notice->price_version,
                'plan' => $notice->plan_slug,
                'cycle' => $notice->cycle,
                'currency' => $notice->currency,
                'old_amount_minor' => $notice->old_amount_minor,
                'new_amount_minor' => $notice->new_amount_minor,
                'effective_at' => $notice->effective_at->toIso8601String(),
            ],
        ));
    }
}
