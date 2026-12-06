<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Listeners;

use FountainTrade\Billing\Events\SubscriptionCanceled;
use FountainTrade\Billing\Events\SubscriptionGranted;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordBillingAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(SubscriptionGranted|SubscriptionCanceled $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $event instanceof SubscriptionGranted ? 'billing.subscription.granted' : 'billing.subscription.canceled',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'billing_subscription',
                subjectId: $event->subscriptionId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }
}
