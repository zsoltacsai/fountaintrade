<?php

declare(strict_types=1);

namespace FountainTrade\Core\Listeners;

use FountainTrade\Core\Events\FeatureFlagChanged;
use Psr\Log\LoggerInterface;

final readonly class LogFeatureFlagChange
{
    public function __construct(private LoggerInterface $logger) {}

    public function handle(FeatureFlagChanged $event): void
    {
        $this->logger->notice('feature_flag.changed', $event->toAuditContext());
    }
}
