<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Listeners;

use FountainTrade\Billing\Events\BillingAuditEvent;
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

    public function handle(BillingAuditEvent $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $event->auditAction(),
                tenantId: $event->auditTenantId(),
                actorId: $event->auditActorId(),
                subjectType: $event->auditSubjectType(),
                subjectId: $event->auditSubjectId(),
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt(),
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }
}
