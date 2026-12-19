<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\PlatformSetting;
use FountainTrade\Billing\Subscriptions\PlatformBillingQueries;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class CheckoutStarter
{
    public const string ADDONS_FLAG = 'billing.addon-checkout';

    public function __construct(
        private CheckoutGate $gate,
        private PublicPriceCatalog $catalog,
        private TenantPriceQuoter $quoter,
        private TenantDirectory $directory,
        private PlatformBillingQueries $queries,
        private ConfigRepository $config,
        private DatabaseManager $database,
        private Dispatcher $events,
        private LoggerInterface $logger,
        private FeatureFlags $features,
    ) {}

    /**
     * @param  list<string>  $addons
     *
     * @throws CheckoutNotAllowed
     * @throws PriceNotAvailable
     */
    public function start(
        int $tenantId,
        int $userId,
        string $planSlug,
        array $addons,
        BillingCycle $cycle,
        string $successUrl,
        string $cancelUrl,
    ): string {
        $addons = array_values(array_unique($addons));
        sort($addons);

        if ($addons !== [] && ! $this->features->active(self::ADDONS_FLAG, FeatureContext::platform())) {
            throw CheckoutNotAllowed::because('addons_unavailable');
        }

        $provider = $this->gate->provider() ?? throw CheckoutNotAllowed::because($this->gate->reason() ?? 'provider_unavailable');
        $detail = $this->directory->find($tenantId) ?? throw CheckoutNotAllowed::because('tenant_not_found');

        if (! in_array($detail->summary->countryCode, $this->paidCountries(), true)) {
            throw CheckoutNotAllowed::because('country_not_supported');
        }

        $existing = $this->queries->subscription($tenantId);

        if ($existing !== null
            && $existing->billing_mode === BillingMode::Paid
            && in_array($existing->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            throw CheckoutNotAllowed::because('already_subscribed');
        }

        $quote = $this->quoter->quote($tenantId, $planSlug, $addons, $this->catalog->currencyFor($detail->summary->currencyCode), $cycle);

        $supersededRefs = array_values(array_filter(CheckoutSession::query()
            ->where('status', CheckoutSession::PENDING)
            ->where('provider', $provider->name())
            ->where('livemode', $provider->mode()->isLive())
            ->whereNotNull('provider_session_ref')
            ->pluck('provider_session_ref')
            ->all(), is_string(...)));

        try {
            $session = $this->database->transaction(function () use ($tenantId, $userId, $planSlug, $cycle, $addons, $quote, $provider): CheckoutSession {
                CheckoutSession::query()->where('status', CheckoutSession::PENDING)->update([
                    'status' => CheckoutSession::EXPIRED,
                    'pending_tenant_id' => null,
                ]);

                $session = new CheckoutSession([
                    'public_id' => strtolower((string) Str::ulid()),
                    'plan_slug' => $planSlug,
                    'cycle' => $cycle->value,
                    'currency' => $quote->currency,
                    'addons' => $addons,
                    'amount_minor' => $quote->total->amount,
                    'price_version' => $quote->priceVersion,
                    'status' => CheckoutSession::PENDING,
                    'provider' => $provider->name(),
                    'livemode' => $provider->mode()->isLive(),
                    'created_by' => $userId,
                    'expires_at' => Carbon::instance(CarbonImmutable::now()->addHours($this->ttlHours())),
                ]);
                $session->forceFill(['pending_tenant_id' => $tenantId])->save();

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw CheckoutNotAllowed::because('in_progress');
        }

        $this->expireAtProvider($provider, $supersededRefs, $tenantId);

        try {
            $redirect = $provider->createCheckout(new CheckoutIntent(
                clientReference: $session->public_id,
                planSlug: $planSlug,
                addons: $addons,
                cycle: $cycle,
                currency: $quote->currency,
                amountMinor: $quote->total->amount,
                successUrl: $successUrl,
                cancelUrl: $cancelUrl,
                operationKey: 'billing:checkout:'.$session->public_id,
            ));
        } catch (Throwable $exception) {
            $session->close(CheckoutSession::EXPIRED);
            $this->logger->error('billing.checkout.provider_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            throw CheckoutNotAllowed::because('provider_error');
        }

        $session->forceFill(['provider_session_ref' => $redirect->providerSessionRef])->save();

        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: 'billing.checkout.started',
            tenantId: $tenantId,
            subscriptionId: null,
            previousStatus: $existing?->status->value,
            status: null,
            source: 'user:'.$userId,
            actorId: $userId,
            reason: null,
            occurredAt: CarbonImmutable::now(),
            details: [
                'checkout_id' => $session->public_id,
                'plan' => $planSlug,
                'cycle' => $cycle->value,
                'currency' => $quote->currency,
                'amount_minor' => $quote->total->amount,
                'price_version' => $quote->priceVersion,
                'provider' => $provider->name(),
            ],
            subjectType: 'billing_checkout',
            subjectId: $session->public_id,
        ));

        return $redirect->url;
    }

    /**
     * @param  list<string>  $sessionRefs
     */
    private function expireAtProvider(PaymentProvider $provider, array $sessionRefs, int $tenantId): void
    {
        foreach ($sessionRefs as $ref) {
            try {
                $provider->expireCheckout($ref);
            } catch (Throwable $exception) {
                $this->logger->warning('billing.checkout.expire_failed', ['tenant' => $tenantId, 'error' => $exception::class]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function paidCountries(): array
    {
        $setting = PlatformSetting::query()->where('key', 'paid_countries')->first()?->value;
        $countries = is_array($setting) ? $setting : $this->config->get('billing.paid_countries', ['HU']);

        return is_array($countries) ? array_values(array_filter($countries, is_string(...))) : ['HU'];
    }

    private function ttlHours(): int
    {
        $hours = $this->config->get('billing.checkout_ttl_hours', 24);

        return is_int($hours) && $hours > 0 ? $hours : 24;
    }
}
