<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Trial;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class TrialStarter
{
    public function __construct(
        private TrialClaims $claims,
        private SubscriptionManager $subscriptions,
        private TenantDirectory $directory,
        private ManagesTenantContext $tenants,
        private ConfigRepository $config,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    public function start(int $tenantId, ?int $userId): ?SubscriptionData
    {
        $detail = $this->directory->find($tenantId);

        if ($detail === null || $this->hasSubscription($tenantId)) {
            return null;
        }

        if (! $this->claims->configured()) {
            $this->logger->error('billing.trial_identity_key_missing', ['tenant_id' => $tenantId]);

            return null;
        }

        $owner = $userId === null ? null : User::query()->find($userId);
        $identities = $this->claims->identities($detail->taxNumber, $detail->contactEmail ?? '', $owner instanceof User ? $owner->email : '');
        $now = CarbonImmutable::now();

        $claimed = $identities !== [] && $this->claims->claim($tenantId, $identities, $now);

        if (! $claimed) {
            if ($identities !== [] && $this->claims->heldBy($tenantId, $identities)) {
                return null;
            }

            $this->events->dispatch(new SubscriptionLifecycleEvent(
                action: 'billing.trial.denied',
                tenantId: $tenantId,
                subscriptionId: null,
                previousStatus: null,
                status: null,
                source: 'system:trial',
                actorId: $userId,
                reason: $identities === [] ? 'no_identity' : 'already_used',
                occurredAt: $now,
            ));

            return null;
        }

        try {
            return $this->subscriptions->startTrial(
                $tenantId,
                $this->planSlug(),
                $now->addDays($this->trialDays()),
                'system:trial',
                $userId,
            );
        } catch (Throwable $exception) {
            $this->claims->release($tenantId);
            $this->logger->error('billing.trial_start_failed', ['tenant_id' => $tenantId, 'error' => $exception::class]);

            return null;
        }
    }

    private function hasSubscription(int $tenantId): bool
    {
        return $this->tenants->runAs($tenantId, static fn (): bool => Subscription::query()->exists());
    }

    private function planSlug(): string
    {
        $slug = $this->config->get('billing.trial_plan', 'business');

        return is_string($slug) && $slug !== '' ? $slug : 'business';
    }

    private function trialDays(): int
    {
        $days = $this->config->get('billing.trial_days', 30);

        return is_int($days) && $days > 0 ? $days : 30;
    }
}
