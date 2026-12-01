<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Events\InvoiceDeleted;
use FountainTrade\Invoicing\Events\InvoiceDrafted;
use FountainTrade\Invoicing\Events\InvoiceUpdated;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordInvoiceAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(InvoiceDrafted|InvoiceUpdated|InvoiceDeleted $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'invoicing_invoice',
                subjectId: $event->invoiceId,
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

    private function action(InvoiceDrafted|InvoiceUpdated|InvoiceDeleted $event): string
    {
        return match (true) {
            $event instanceof InvoiceDrafted => 'invoicing.invoice.drafted',
            $event instanceof InvoiceUpdated => 'invoicing.invoice.updated',
            $event instanceof InvoiceDeleted => 'invoicing.invoice.deleted',
        };
    }
}
