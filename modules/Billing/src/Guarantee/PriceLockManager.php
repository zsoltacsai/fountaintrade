<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Guarantee;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\PlatformSetting;
use FountainTrade\Billing\Models\PriceLock;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class PriceLockManager
{
    public const string FLAG = 'billing.price-guarantee';

    public const string WINDOW_SETTING = 'early_customer_guarantee_until';

    public const int REACTIVATION_DAYS = 30;

    public const int DEFAULT_MONTHS = 12;

    public function __construct(
        private ManagesTenantContext $tenants,
        private FeatureFlags $features,
        private Dispatcher $events,
        private PriceList $prices,
        private LoggerInterface $logger,
    ) {}

    public function enabled(): bool
    {
        return $this->features->active(self::FLAG, FeatureContext::platform());
    }

    public function activeFor(int $tenantId): ?PriceLock
    {
        if (! $this->enabled()) {
            return null;
        }

        $lock = $this->tenants->runAs($tenantId, static fn (): ?PriceLock => PriceLock::query()->first());

        if (! $lock instanceof PriceLock || $lock->released_at !== null || $lock->locked_until->isPast()) {
            return null;
        }

        $canceledAt = Subscription::withoutTenantScope()->where('id', $lock->subscription_id)->value('canceled_at');

        if ($canceledAt !== null && Carbon::parse($canceledAt)->addDays(self::REACTIVATION_DAYS)->isPast()) {
            return null;
        }

        return $lock;
    }

    public function coversPlan(PriceLock $lock, string $planSlug): bool
    {
        $current = Subscription::withoutTenantScope()->where('id', $lock->subscription_id)->value('plan_slug');

        return is_string($current) && $current === $planSlug && ($lock->plan_slug ?? $current) === $planSlug;
    }

    public function grant(int $tenantId, string $currency, string $source, ?int $actorId, ?string $reason, int $months = self::DEFAULT_MONTHS, ?int $version = null, ?string $planSlug = null): ?PriceLock
    {
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();
        $version ??= $this->prices->activeVersion();

        if (! $subscription instanceof Subscription || $version === null || $months < 1) {
            return null;
        }

        $until = CarbonImmutable::now()->addMonthsNoOverflow($months);

        $lock = $this->tenants->runAs($tenantId, function () use ($subscription, $currency, $source, $actorId, $reason, $version, $until, $planSlug): PriceLock {
            $lock = PriceLock::query()->first() ?? new PriceLock;
            $lock->fill([
                'subscription_id' => $subscription->id,
                'plan_slug' => $planSlug,
                'price_version' => $version,
                'currency' => strtoupper($currency),
                'locked_until' => Carbon::instance($until),
                'source' => $source,
                'reason' => $reason,
                'granted_by' => $actorId,
                'released_at' => null,
                'released_reason' => null,
            ]);
            $lock->save();

            return $lock;
        });

        $this->audit('billing.price_lock.granted', $subscription, $source, $actorId, $reason, [
            'price_version' => $version,
            'plan_slug' => $planSlug,
            'currency' => strtoupper($currency),
            'locked_until' => $until->toIso8601String(),
        ]);

        return $lock;
    }

    public function release(int $tenantId, ?int $actorId, string $reason): bool
    {
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();
        $released = $this->tenants->runAs($tenantId, static function () use ($reason): bool {
            $lock = PriceLock::query()->whereNull('released_at')->first();

            if (! $lock instanceof PriceLock) {
                return false;
            }

            $lock->forceFill(['released_at' => now(), 'released_reason' => $reason])->save();

            return true;
        });

        if ($released && $subscription instanceof Subscription) {
            $this->audit('billing.price_lock.released', $subscription, 'admin', $actorId, $reason, []);
        }

        return $released;
    }

    public function grantEarlyCustomer(Subscription $subscription, ProviderSubscriptionState $state): ?PriceLock
    {
        if (! $this->enabled() || ! $state->livemode || $state->currency === null) {
            return null;
        }

        $window = PlatformSetting::query()->where('key', self::WINDOW_SETTING)->first()?->value;

        if (! is_string($window) || $window === '' || ! $this->windowOpen($window)) {
            return null;
        }

        if ($this->tenants->runAs($subscription->tenant_id, static fn (): bool => PriceLock::query()->exists())) {
            return null;
        }

        $session = CheckoutSession::withoutTenantScope()->where('public_id', $state->clientReference)->where('tenant_id', $subscription->tenant_id);
        $sessionVersion = $session->value('price_version');

        if (! is_int($sessionVersion)) {
            $this->logger->warning('billing.price_lock.version_unknown', ['tenant' => $subscription->tenant_id]);

            return null;
        }

        try {
            return $this->grant($subscription->tenant_id, $state->currency, PriceLock::EARLY_CUSTOMER, null, null, self::DEFAULT_MONTHS, $sessionVersion, $session->value('plan_slug'));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function windowOpen(string $until): bool
    {
        try {
            return CarbonImmutable::parse($until)->isFuture();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, scalar|null>  $details
     */
    private function audit(string $action, Subscription $subscription, string $source, ?int $actorId, ?string $reason, array $details): void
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
            details: $details,
        ));
    }
}
