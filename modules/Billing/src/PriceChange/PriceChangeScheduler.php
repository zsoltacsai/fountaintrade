<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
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
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Prices\PriceBook;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class PriceChangeScheduler
{
    public const int NOTICE_DAYS = 30;

    public function __construct(
        private PriceChangeFlag $flag,
        private PriceList $prices,
        private EloquentPublicPriceCatalog $catalog,
        private PaymentProviderRegistry $providers,
        private PriceLockManager $locks,
        private ManagesTenantContext $tenants,
        private PriceChangeNotifier $notifier,
        private PriceChangeAudit $audit,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{scheduled: int, skipped: array<string, int>}
     *
     * @throws InvalidPriceChange
     */
    public function schedule(int $version, string $reason, ?int $actorId, bool $dryRun, ?CarbonImmutable $now = null): array
    {
        if (! $this->flag->enabled()) {
            throw InvalidPriceChange::because(InvalidPriceChange::DISABLED);
        }

        if ($this->prices->activeVersion() !== $version) {
            throw InvalidPriceChange::because(InvalidPriceChange::NOT_ACTIVE);
        }

        $now ??= CarbonImmutable::now();
        $book = $this->prices->version($version);
        $scheduled = 0;
        $skipped = [];

        Subscription::withoutTenantScope()
            ->where('billing_mode', BillingMode::Paid->value)
            ->where('status', SubscriptionStatus::Active->value)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($version, $book, $reason, $actorId, $dryRun, $now, &$scheduled, &$skipped): void {
                $outcome = $this->consider($subscription, $version, $book, $reason, $actorId, $dryRun, $now);

                if ($outcome === null) {
                    $scheduled++;

                    return;
                }

                $skipped[$outcome] = ($skipped[$outcome] ?? 0) + 1;
            });

        ksort($skipped);

        return ['scheduled' => $scheduled, 'skipped' => $skipped];
    }

    private function consider(Subscription $subscription, int $version, PriceBook $book, string $reason, ?int $actorId, bool $dryRun, CarbonImmutable $now): ?string
    {
        $tenantId = $subscription->tenant_id;

        if (PriceChangeNotice::withoutTenantScope()->where('tenant_id', $tenantId)->where('subscription_id', $subscription->id)->where('price_version', $version)->exists()) {
            return 'already_scheduled';
        }

        $lock = $this->locks->activeFor($tenantId);

        if ($lock !== null && $this->locks->coversPlan($lock, $subscription->plan_slug)) {
            return 'price_locked';
        }

        $link = ProviderSubscription::withoutTenantScope()->where('tenant_id', $tenantId)->where('subscription_id', $subscription->id)->first();
        $provider = $link instanceof ProviderSubscription ? $this->providers->get($link->provider) : null;

        if (! $link instanceof ProviderSubscription || ! $provider instanceof PaymentProvider) {
            return 'provider_unlinked';
        }

        $state = $this->state($provider, $link, $tenantId);

        if (! $state instanceof ProviderSubscriptionState || $state->status !== ProviderSubscriptionStatus::Active) {
            return 'provider_unavailable';
        }

        if ($state->cancelAtPeriodEnd || $this->cancellationScheduled($tenantId)) {
            return 'cancellation_pending';
        }

        $cycle = $state->cycle === null ? null : BillingCycle::tryFrom($state->cycle);

        if ($cycle === null || $state->amountMinor === null || $state->currency === null || $state->currentPeriodEnd === null) {
            return 'provider_incomplete';
        }

        if ($state->planSlug !== $subscription->plan_slug) {
            return 'plan_mismatch';
        }

        $currency = strtoupper($state->currency);

        try {
            $quote = $this->catalog->quoteFromBook($book, $subscription->plan_slug, $state->addons, $currency, $cycle);
        } catch (PriceNotAvailable) {
            return 'price_unavailable';
        }

        if ($quote->total->minorAmount() <= $state->amountMinor) {
            return 'not_increase';
        }

        if ($dryRun) {
            return null;
        }

        $notice = $this->create($subscription, $version, $cycle, $currency, $state, $quote->total->minorAmount(), $this->effectiveAt($state->currentPeriodEnd, $cycle, $now), $reason, $actorId);

        if (! $notice instanceof PriceChangeNotice) {
            return 'already_scheduled';
        }

        $this->audit->record('billing.price_change.scheduled', $subscription, $notice, $actorId === null ? 'system' : 'admin', $actorId, $reason);
        $this->notifier->notify($notice);

        return null;
    }

    private function state(PaymentProvider $provider, ProviderSubscription $link, int $tenantId): ?ProviderSubscriptionState
    {
        try {
            return $provider->retrieveSubscription($link->provider_subscription_ref);
        } catch (Throwable $exception) {
            $this->logger->error('billing.price_change.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            return null;
        }
    }

    private function cancellationScheduled(int $tenantId): bool
    {
        return SubscriptionChange::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('kind', SubscriptionChange::CANCEL)
            ->where('status', SubscriptionChange::SCHEDULED)
            ->exists();
    }

    private function effectiveAt(CarbonImmutable $periodEnd, BillingCycle $cycle, CarbonImmutable $now): CarbonImmutable
    {
        $earliest = $now->addDays(self::NOTICE_DAYS);
        $effective = $periodEnd;

        while ($effective->lessThan($earliest)) {
            $effective = $cycle === BillingCycle::Yearly ? $effective->addYearNoOverflow() : $effective->addMonthNoOverflow();
        }

        return $effective;
    }

    private function create(Subscription $subscription, int $version, BillingCycle $cycle, string $currency, ProviderSubscriptionState $state, int $newAmount, CarbonImmutable $effectiveAt, string $reason, ?int $actorId): ?PriceChangeNotice
    {
        try {
            return $this->tenants->runAs($subscription->tenant_id, static fn (): PriceChangeNotice => PriceChangeNotice::query()->create([
                'subscription_id' => $subscription->id,
                'price_version' => $version,
                'plan_slug' => $subscription->plan_slug,
                'cycle' => $cycle->value,
                'currency' => $currency,
                'addons' => $state->addons === [] ? null : $state->addons,
                'old_amount_minor' => (int) $state->amountMinor,
                'new_amount_minor' => $newAmount,
                'effective_at' => Carbon::instance($effectiveAt),
                'status' => PriceChangeNotice::PENDING,
                'reason' => $reason,
                'scheduled_by' => $actorId,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
