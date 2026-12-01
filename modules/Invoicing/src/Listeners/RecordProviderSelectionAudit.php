<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Events\InvoiceProviderSelected;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordProviderSelectionAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(InvoiceProviderSelected $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'invoicing.provider.selected',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'invoicing_provider',
                subjectId: $event->providerCode,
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
