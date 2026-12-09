<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\WebhookEvent;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Carbon;

final readonly class ProviderReconciler
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private ConfigRepository $config,
    ) {}

    /**
     * @return array{checked: int, drifted: int}
     */
    public function reconcile(CarbonImmutable $now): array
    {
        $provider = $this->providers->active();

        if (! $provider instanceof PaymentProvider) {
            return ['checked' => 0, 'drifted' => 0];
        }

        $checked = 0;
        $drifted = 0;

        ProviderSubscription::withoutTenantScope()
            ->where('provider', $provider->name())
            ->orderBy('id')
            ->each(function (ProviderSubscription $link) use ($provider, $now, &$checked, &$drifted): void {
                $state = $provider->retrieveSubscription($link->provider_subscription_ref);
                $local = Subscription::withoutTenantScope()->find($link->subscription_id);

                $drift = $this->drift($state, $local?->status);

                $link->forceFill([
                    'drift' => $drift,
                    'last_reconciled_at' => Carbon::instance($now),
                ])->save();

                $checked++;
                $drifted += $drift === null ? 0 : 1;
            });

        return ['checked' => $checked, 'drifted' => $drifted];
    }

    public function prunePayloads(CarbonImmutable $now): int
    {
        $days = $this->config->get('billing.webhook_payload_retention_days', 30);

        return WebhookEvent::query()
            ->whereNotNull('payload')
            ->where('received_at', '<', Carbon::instance($now->subDays(is_int($days) && $days > 0 ? $days : 30)))
            ->update(['payload' => null]);
    }

    private function drift(?ProviderSubscriptionState $state, ?SubscriptionStatus $local): ?string
    {
        if (! $state instanceof ProviderSubscriptionState) {
            return 'provider_subscription_missing';
        }

        if (! $local instanceof SubscriptionStatus) {
            return 'local_subscription_missing';
        }

        $consistent = match ($state->status) {
            ProviderSubscriptionStatus::Active => $local === SubscriptionStatus::Active,
            ProviderSubscriptionStatus::PastDue => in_array($local, [SubscriptionStatus::PastDue, SubscriptionStatus::Suspended], true),
            ProviderSubscriptionStatus::Canceled => $local === SubscriptionStatus::Canceled,
            ProviderSubscriptionStatus::Paused => true,
        };

        return $consistent ? null : 'provider_'.$state->status->value.'_local_'.$local->value;
    }
}
