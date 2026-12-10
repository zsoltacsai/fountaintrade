<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Contracts\ProviderCancellationFailed;
use FountainTrade\Billing\Models\ProviderSubscription;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ProviderSubscriptionTerminator
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ProviderCancellationFailed
     */
    public function terminate(int $tenantId): int
    {
        $links = ProviderSubscription::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('provider_status', '!=', ProviderSubscriptionStatus::Canceled->value)
            ->get();
        $terminated = 0;

        foreach ($links as $link) {
            $provider = $this->providers->get($link->provider);

            if (! $provider instanceof PaymentProvider) {
                throw ProviderCancellationFailed::because('provider_unavailable');
            }

            if ($provider->mode()->isLive() === $link->livemode) {
                $this->cancel($provider, $link, $tenantId);
            } elseif ($link->livemode) {
                throw ProviderCancellationFailed::because('mode_mismatch');
            }

            ProviderSubscription::withoutTenantScope()->whereKey($link->id)->update(['provider_status' => ProviderSubscriptionStatus::Canceled->value]);
            $terminated++;
        }

        return $terminated;
    }

    /**
     * @throws ProviderCancellationFailed
     */
    private function cancel(PaymentProvider $provider, ProviderSubscription $link, int $tenantId): void
    {
        try {
            $provider->cancelNow($link->provider_subscription_ref, 'billing:cancel_now:'.$link->provider_subscription_ref);
        } catch (Throwable $exception) {
            $this->logger->error('billing.provider.cancel_now_failed', ['tenant' => $tenantId, 'error' => $exception::class]);

            throw ProviderCancellationFailed::because('provider_error');
        }
    }
}
