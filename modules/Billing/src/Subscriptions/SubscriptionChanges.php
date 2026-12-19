<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PriceQuote;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionChange;
use FountainTrade\Billing\Payments\PaymentProvider;
use FountainTrade\Billing\Payments\PaymentProviderRegistry;
use FountainTrade\Billing\Payments\ProviderRequestFailed;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Payments\ProviderSubscriptionStatus;
use FountainTrade\Billing\Payments\SubscriptionChangeIntent;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class SubscriptionChanges
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private PlatformBillingQueries $queries,
        private TenantDirectory $directory,
        private PublicPriceCatalog $catalog,
        private TenantPriceQuoter $quoter,
        private SubscriptionManager $manager,
        private ManagesTenantContext $tenants,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{cancellation_scheduled: bool, cancellation_effective_at: string|null, can_cancel: bool, can_withdraw: bool, can_change: bool, can_portal: bool}
     */
    public function overview(int $tenantId): array
    {
        $subscription = $this->queries->subscription($tenantId);
        $scheduled = $this->scheduled($tenantId);
        if (! $subscription instanceof Subscription) {
            return [
                'cancellation_scheduled' => false,
                'cancellation_effective_at' => null,
                'can_cancel' => false,
                'can_withdraw' => false,
                'can_change' => false,
                'can_portal' => false,
            ];
        }

        $link = $this->link($subscription);
        $provider = $link instanceof ProviderSubscription ? $this->providers->get($link->provider) : null;
        $paidActive = $this->isPaidActive($subscription);
        $trialing = $subscription->billing_mode === BillingMode::Trial && $subscription->status === SubscriptionStatus::Trialing;

        return [
            'cancellation_scheduled' => $scheduled instanceof SubscriptionChange,
            'cancellation_effective_at' => $scheduled?->effective_at?->toIso8601String(),
            'can_cancel' => $scheduled === null && (($paidActive && $provider instanceof PaymentProvider) || $trialing),
            'can_withdraw' => $scheduled instanceof SubscriptionChange && ($trialing || $provider instanceof PaymentProvider),
            'can_change' => $paidActive && $provider instanceof PaymentProvider && $scheduled === null,
            'can_portal' => $provider instanceof PaymentProvider
                && $subscription->billing_mode === BillingMode::Paid
                && in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true),
        ];
    }

    /**
     * @throws ChangeNotAllowed
     */
    public function scheduleCancel(int $tenantId, int $actorId): SubscriptionChange
    {
        $subscription = $this->queries->subscription($tenantId) ?? throw ChangeNotAllowed::because('no_subscription');
        $paid = $this->isPaidActive($subscription);
        $trialing = $subscription->billing_mode === BillingMode::Trial && $subscription->status === SubscriptionStatus::Trialing;

        if (! $paid && ! $trialing) {
            throw ChangeNotAllowed::because('not_cancelable');
        }

        $existing = $this->scheduled($tenantId);

        if ($existing instanceof SubscriptionChange) {
            return $existing;
        }

        $providerRef = null;
        $provider = null;
        $rawEffectiveAt = $subscription->trial_ends_at;

        if ($paid) {
            $link = $this->link($subscription) ?? throw ChangeNotAllowed::because('provider_unlinked');
            $provider = $this->providers->get($link->provider) ?? throw ChangeNotAllowed::because('provider_unavailable');
            $providerRef = $link->provider_subscription_ref;
            $rawEffectiveAt = $link->current_period_end;
        }
        $effectiveAt = $rawEffectiveAt === null ? null : CarbonImmutable::instance($rawEffectiveAt);

        try {
            $change = $this->createScheduled($tenantId, $subscription, $effectiveAt, 'user:'.$actorId, $actorId);
        } catch (UniqueConstraintViolationException) {
            return $this->scheduled($tenantId) ?? throw ChangeNotAllowed::because('not_cancelable');
        }

        if ($provider instanceof PaymentProvider) {
            try {
                $provider->setCancelAtPeriodEnd((string) $providerRef, true, 'billing:cancel:'.$change->id);
            } catch (Throwable $exception) {
                $this->tenants->runAs($tenantId, static fn () => $change->close(SubscriptionChange::WITHDRAWN));
                $this->logger->error('billing.cancellation.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

                throw ChangeNotAllowed::because('provider_error');
            }
        }

        $this->audit('billing.cancellation.scheduled', $subscription, 'user:'.$actorId, $actorId, 'cancel_at_period_end', $effectiveAt);

        return $change;
    }

    /**
     * @throws ChangeNotAllowed
     */
    public function withdrawCancel(int $tenantId, int $actorId): void
    {
        $change = $this->scheduled($tenantId) ?? throw ChangeNotAllowed::because('nothing_scheduled');
        $subscription = $this->queries->subscription($tenantId) ?? throw ChangeNotAllowed::because('no_subscription');

        if ($subscription->billing_mode === BillingMode::Paid) {
            $link = $this->link($subscription) ?? throw ChangeNotAllowed::because('provider_unlinked');
            $provider = $this->providers->get($link->provider) ?? throw ChangeNotAllowed::because('provider_unavailable');

            try {
                $provider->setCancelAtPeriodEnd($link->provider_subscription_ref, false, 'billing:cancel:withdraw:'.$change->id);
            } catch (Throwable $exception) {
                $this->logger->error('billing.cancellation.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

                throw ChangeNotAllowed::because('provider_error');
            }
        }

        $this->tenants->runAs($tenantId, static fn () => $change->close(SubscriptionChange::WITHDRAWN));
        $this->audit('billing.cancellation.withdrawn', $subscription, 'user:'.$actorId, $actorId, 'cancel_withdrawn', null);
    }

    /**
     * @throws ChangeNotAllowed
     * @throws PriceNotAvailable
     */
    public function upgrade(int $tenantId, int $actorId, string $planSlug, BillingCycle $cycle): void
    {
        $subscription = $this->queries->subscription($tenantId) ?? throw ChangeNotAllowed::because('no_subscription');

        if ($subscription->billing_mode === BillingMode::Paid && $subscription->status === SubscriptionStatus::PastDue) {
            throw ChangeNotAllowed::because('payment_due');
        }

        if (! $this->isPaidActive($subscription) || $this->scheduled($tenantId) instanceof SubscriptionChange) {
            throw ChangeNotAllowed::because('not_changeable');
        }

        $link = $this->link($subscription) ?? throw ChangeNotAllowed::because('provider_unlinked');
        $provider = $this->providers->get($link->provider) ?? throw ChangeNotAllowed::because('provider_unavailable');

        try {
            $state = $provider->retrieveSubscription($link->provider_subscription_ref);
        } catch (Throwable $exception) {
            $this->logger->error('billing.change.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            throw ChangeNotAllowed::because('provider_error');
        }

        if (! $state instanceof ProviderSubscriptionState || $state->status !== ProviderSubscriptionStatus::Active || $state->cycle === null) {
            throw ChangeNotAllowed::because('provider_error');
        }

        if ($state->cancelAtPeriodEnd) {
            throw ChangeNotAllowed::because('cancellation_pending');
        }

        $currentCycle = BillingCycle::tryFrom($state->cycle) ?? throw ChangeNotAllowed::because('provider_error');

        if ($planSlug === $subscription->plan_slug && $cycle === $currentCycle) {
            throw ChangeNotAllowed::because('no_change');
        }

        $currency = $this->currency($tenantId);
        $addons = array_values(array_filter($subscription->addons ?? [], is_string(...)));
        $target = $this->quoter->quote($tenantId, $planSlug, $addons, $currency, $cycle);
        $current = $this->quoter->quote($tenantId, $subscription->plan_slug, $addons, $currency, $currentCycle);

        $cycleUpgrade = $planSlug === $subscription->plan_slug && $currentCycle === BillingCycle::Monthly && $cycle === BillingCycle::Yearly;

        $cycleDowngrade = $planSlug === $subscription->plan_slug && $currentCycle === BillingCycle::Yearly && $cycle === BillingCycle::Monthly;

        if ($cycleDowngrade || (! $cycleUpgrade && $this->monthlyEquivalent($target) <= $this->monthlyEquivalent($current))) {
            throw ChangeNotAllowed::because('downgrade_unavailable');
        }

        try {
            $provider->changeSubscription($link->provider_subscription_ref, new SubscriptionChangeIntent(
                $planSlug,
                $cycle,
                $target->currency,
                $target->total->amount,
                'billing:change:'.$subscription->public_id.':'.$planSlug.':'.$cycle->value.':'.$state->planSlug.':'.strtolower((string) Str::ulid()),
            ));
        } catch (Throwable $exception) {
            $this->logger->error('billing.change.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            throw ChangeNotAllowed::because($this->requiresPaymentAction($exception) ? 'payment_action_required' : 'provider_error');
        }

        $this->manager->changePlan($tenantId, $planSlug, 'user:'.$actorId, $actorId);
    }

    private function requiresPaymentAction(Throwable $exception): bool
    {
        return $exception instanceof ProviderRequestFailed
            && ($exception->status === 402 || str_starts_with($exception->reason, 'subscription_payment_intent') || in_array($exception->reason, ['authentication_required', 'card_declined', 'payment_intent_authentication_failure'], true));
    }

    /**
     * @throws ChangeNotAllowed
     */
    public function portalUrl(int $tenantId, string $returnUrl): string
    {
        $subscription = $this->queries->subscription($tenantId) ?? throw ChangeNotAllowed::because('no_subscription');

        if ($subscription->billing_mode !== BillingMode::Paid) {
            throw ChangeNotAllowed::because('not_changeable');
        }

        $link = $this->link($subscription) ?? throw ChangeNotAllowed::because('provider_unlinked');
        $provider = $this->providers->get($link->provider) ?? throw ChangeNotAllowed::because('provider_unavailable');

        try {
            return $provider->portalUrl($link->provider_subscription_ref, $returnUrl);
        } catch (Throwable $exception) {
            $this->logger->error('billing.portal.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            throw ChangeNotAllowed::because('provider_error');
        }
    }

    public function syncFromProvider(Subscription $subscription, ProviderSubscriptionState $state): void
    {
        if ($subscription->billing_mode !== BillingMode::Paid || $subscription->status !== SubscriptionStatus::Active) {
            return;
        }

        $tenantId = $subscription->tenant_id;
        $scheduled = $this->scheduled($tenantId);

        if ($state->cancelAtPeriodEnd && $scheduled === null) {
            $effectiveAt = $state->currentPeriodEnd;

            try {
                $this->createScheduled($tenantId, $subscription, $effectiveAt, 'provider', null);
            } catch (UniqueConstraintViolationException) {
                return;
            }

            $this->audit('billing.cancellation.scheduled', $subscription, 'provider', null, 'cancel_at_period_end', $effectiveAt);
        }

        if (! $state->cancelAtPeriodEnd && $scheduled instanceof SubscriptionChange) {
            $this->tenants->runAs($tenantId, static fn () => $scheduled->close(SubscriptionChange::WITHDRAWN));
            $this->audit('billing.cancellation.withdrawn', $subscription, 'provider', null, 'cancel_withdrawn', null);
        }
    }

    private function createScheduled(int $tenantId, Subscription $subscription, ?CarbonImmutable $effectiveAt, string $source, ?int $actorId): SubscriptionChange
    {
        return $this->tenants->runAs($tenantId, static function () use ($tenantId, $subscription, $effectiveAt, $source, $actorId): SubscriptionChange {
            $change = new SubscriptionChange([
                'subscription_id' => $subscription->id,
                'kind' => SubscriptionChange::CANCEL,
                'status' => SubscriptionChange::SCHEDULED,
                'effective_at' => $effectiveAt === null ? null : Carbon::instance($effectiveAt),
                'source' => $source,
                'requested_by' => $actorId,
            ]);
            $change->forceFill(['scheduled_tenant_id' => $tenantId])->save();

            return $change;
        });
    }

    private function scheduled(int $tenantId): ?SubscriptionChange
    {
        return $this->tenants->runAs($tenantId, static fn (): ?SubscriptionChange => SubscriptionChange::query()
            ->where('kind', SubscriptionChange::CANCEL)
            ->where('status', SubscriptionChange::SCHEDULED)
            ->first());
    }

    private function link(Subscription $subscription): ?ProviderSubscription
    {
        return ProviderSubscription::withoutTenantScope()->where('subscription_id', $subscription->id)->first();
    }

    private function isPaidActive(Subscription $subscription): bool
    {
        return $subscription->billing_mode === BillingMode::Paid && $subscription->status === SubscriptionStatus::Active;
    }

    private function currency(int $tenantId): string
    {
        return $this->catalog->currencyFor($this->directory->find($tenantId)?->summary->currencyCode);
    }

    private function monthlyEquivalent(PriceQuote $quote): int
    {
        return $quote->cycle === BillingCycle::Yearly ? intdiv($quote->total->amount, 12) : $quote->total->amount;
    }

    private function audit(string $action, Subscription $subscription, string $source, ?int $actorId, string $reason, ?CarbonImmutable $effectiveAt): void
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
            details: ['effective_at' => $effectiveAt?->toIso8601String(), 'plan' => $subscription->plan_slug],
        ));
    }
}
