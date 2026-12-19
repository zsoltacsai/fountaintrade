<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionChange;
use FountainTrade\Billing\Payments\PaymentProvider;
use FountainTrade\Billing\Payments\PaymentProviderRegistry;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Payments\SubscriptionChangeIntent;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class PriceChangeApplier
{
    public const int LEAD_HOURS = 12;

    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private PriceChangeFlag $flag,
        private PaymentProviderRegistry $providers,
        private PriceLockManager $locks,
        private ManagesTenantContext $tenants,
        private PriceChangeNotifier $notifier,
        private PriceChangeClaim $claim,
        private PriceChangeAudit $audit,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{notified: int, applied: int, skipped: int, deferred: int, failed: int}
     */
    public function run(?CarbonImmutable $now = null): array
    {
        $result = ['notified' => 0, 'applied' => 0, 'skipped' => 0, 'deferred' => 0, 'failed' => 0];

        if (! $this->flag->enabled()) {
            return $result;
        }

        $now ??= CarbonImmutable::now();
        $result['notified'] = $this->notifier->notifyPending();

        PriceChangeNotice::withoutTenantScope()
            ->where('status', PriceChangeNotice::NOTIFIED)
            ->where('effective_at', '<=', Carbon::instance($now->addHours(self::LEAD_HOURS)))
            ->orderBy('id')
            ->each(function (PriceChangeNotice $notice) use (&$result): void {
                $outcome = $this->claim->run($notice, PriceChangeNotice::NOTIFIED, fn (PriceChangeNotice $claimed): string => $this->apply($claimed));

                if ($outcome !== null) {
                    $result[$outcome]++;
                }
            });

        return $result;
    }

    /**
     * @return 'applied'|'skipped'|'deferred'|'failed'
     */
    private function apply(PriceChangeNotice $notice): string
    {
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $notice->tenant_id)->find($notice->subscription_id);

        if (! $subscription instanceof Subscription || $subscription->billing_mode !== BillingMode::Paid) {
            return $this->skip($notice, $subscription, 'subscription_inactive');
        }

        if ($subscription->status === SubscriptionStatus::PastDue) {
            return 'deferred';
        }

        if ($subscription->status !== SubscriptionStatus::Active) {
            return $this->skip($notice, $subscription, 'subscription_inactive');
        }

        if ($subscription->plan_slug !== $notice->plan_slug || $this->sorted($subscription->addons ?? []) !== $this->sorted($notice->addons ?? [])) {
            return $this->skip($notice, $subscription, 'subscription_changed');
        }

        $lock = $this->locks->activeFor($notice->tenant_id);

        if ($lock !== null && $this->locks->coversPlan($lock, $subscription->plan_slug)) {
            return $this->skip($notice, $subscription, 'price_locked');
        }

        if ($this->cancellationScheduled($notice->tenant_id)) {
            return $this->skip($notice, $subscription, 'cancellation_pending');
        }

        $link = ProviderSubscription::withoutTenantScope()->where('tenant_id', $notice->tenant_id)->where('subscription_id', $subscription->id)->first();
        $provider = $link instanceof ProviderSubscription ? $this->providers->get($link->provider) : null;

        if (! $link instanceof ProviderSubscription || ! $provider instanceof PaymentProvider) {
            return $this->skip($notice, $subscription, 'provider_unlinked');
        }

        try {
            $state = $provider->retrieveSubscription($link->provider_subscription_ref);

            if (! $state instanceof ProviderSubscriptionState || $state->status !== ProviderSubscriptionStatus::Active) {
                return $this->skip($notice, $subscription, 'provider_unavailable');
            }

            if ($state->cancelAtPeriodEnd) {
                return $this->skip($notice, $subscription, 'cancellation_pending');
            }

            if ($state->planSlug !== $notice->plan_slug || $state->cycle !== $notice->cycle || $this->sorted($state->addons) !== $this->sorted($notice->addons ?? [])) {
                return $this->skip($notice, $subscription, 'subscription_changed');
            }

            if ($state->amountMinor !== $notice->new_amount_minor) {
                if ($state->amountMinor !== $notice->old_amount_minor) {
                    return $this->skip($notice, $subscription, 'subscription_changed');
                }

                $provider->changeSubscription($link->provider_subscription_ref, new SubscriptionChangeIntent(
                    $notice->plan_slug,
                    BillingCycle::from($notice->cycle),
                    $notice->currency,
                    $notice->new_amount_minor,
                    'billing:price-change:'.$notice->id,
                    false,
                ));
            }
        } catch (Throwable $exception) {
            return $this->failed($notice, $subscription, $exception);
        }

        $this->tenants->runAs($notice->tenant_id, static fn () => $notice->forceFill([
            'status' => PriceChangeNotice::APPLIED,
            'applied_at' => Carbon::now(),
        ])->save());
        $this->audit->record('billing.price_change.applied', $subscription, $notice, 'system', null, null);

        return 'applied';
    }

    /**
     * @return 'skipped'
     */
    private function skip(PriceChangeNotice $notice, ?Subscription $subscription, string $reason): string
    {
        $this->tenants->runAs($notice->tenant_id, static fn () => $notice->forceFill([
            'status' => PriceChangeNotice::SKIPPED,
            'skip_reason' => $reason,
        ])->save());

        if ($subscription instanceof Subscription) {
            $this->audit->record('billing.price_change.skipped', $subscription, $notice, 'system', null, $reason);
        }

        return 'skipped';
    }

    /**
     * @return 'deferred'|'failed'
     */
    private function failed(PriceChangeNotice $notice, Subscription $subscription, Throwable $exception): string
    {
        $attempts = $notice->attempts + 1;
        $final = $attempts >= self::MAX_ATTEMPTS;

        $this->tenants->runAs($notice->tenant_id, static fn () => $notice->forceFill([
            'attempts' => $attempts,
            'status' => $final ? PriceChangeNotice::FAILED : PriceChangeNotice::NOTIFIED,
            'skip_reason' => $final ? 'provider_error' : null,
        ])->save());

        $this->logger->error('billing.price_change.apply_failed', ['tenant' => $notice->tenant_id, 'notice' => $notice->id, 'attempts' => $attempts, 'error' => $exception::class]);

        if ($final) {
            $this->audit->record('billing.price_change.failed', $subscription, $notice, 'system', null, 'provider_error');

            return 'failed';
        }

        return 'deferred';
    }

    private function cancellationScheduled(int $tenantId): bool
    {
        return SubscriptionChange::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('kind', SubscriptionChange::CANCEL)
            ->where('status', SubscriptionChange::SCHEDULED)
            ->exists();
    }

    /**
     * @param  list<string>  $addons
     * @return list<string>
     */
    private function sorted(array $addons): array
    {
        $addons = array_values(array_unique($addons));
        sort($addons);

        return $addons;
    }
}
