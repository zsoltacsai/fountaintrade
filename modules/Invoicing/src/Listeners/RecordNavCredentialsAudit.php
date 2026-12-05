<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordNavCredentialsAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(NavTechnicalUserCredentialsChanged $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'invoicing.nav_credentials.changed',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'nav_technical_user',
                subjectId: $event->tenantId,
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
