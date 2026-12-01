<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordPurchaseAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(SupplierCreated|SupplierUpdated|SupplierDeleted|PurchaseReceived $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: match (true) {
                    $event instanceof PurchaseReceived => 'purchasing_receipt',
                    default => 'purchasing_supplier',
                },
                subjectId: match (true) {
                    $event instanceof PurchaseReceived => $event->receiptId,
                    default => $event->supplierId,
                },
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

    private function action(SupplierCreated|SupplierUpdated|SupplierDeleted|PurchaseReceived $event): string
    {
        return match (true) {
            $event instanceof SupplierCreated => 'purchasing.supplier.created',
            $event instanceof SupplierUpdated => 'purchasing.supplier.updated',
            $event instanceof SupplierDeleted => 'purchasing.supplier.deleted',
            $event instanceof PurchaseReceived => 'purchasing.receipt.received',
        };
    }
}
