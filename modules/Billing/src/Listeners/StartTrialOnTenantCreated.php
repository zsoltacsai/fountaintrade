<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Listeners;

use FountainTrade\Billing\Trial\TrialStarter;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Events\TenantCreated;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class StartTrialOnTenantCreated
{
    public const string FLAG = 'billing.trial';

    public function __construct(
        private TrialStarter $trials,
        private FeatureFlags $features,
        private LoggerInterface $logger,
    ) {}

    public function handle(TenantCreated $event): void
    {
        if (! $this->features->active(self::FLAG, new FeatureContext($event->tenantId, $event->userId))) {
            return;
        }

        try {
            $this->trials->start($event->tenantId, $event->userId);
        } catch (Throwable $exception) {
            $this->logger->error('billing.trial_listener_failed', [
                'tenant_id' => $event->tenantId,
                'error' => $exception::class,
            ]);
        }
    }
}
