<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Events\StockTakeStatusChanged;
use FountainTrade\Inventory\Events\StockThresholdChanged;
use FountainTrade\Inventory\Events\StockTransferred;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordInventoryAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(LocationCreated|LocationUpdated|LocationDeleted|StockChanged|StockThresholdChanged|StockTransferred|StockTakeStatusChanged $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: $this->subjectType($event),
                subjectId: $this->subjectId($event),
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

    private function action(LocationCreated|LocationUpdated|LocationDeleted|StockChanged|StockThresholdChanged|StockTransferred|StockTakeStatusChanged $event): string
    {
        return match (true) {
            $event instanceof LocationCreated => 'inventory.location.created',
            $event instanceof LocationUpdated => 'inventory.location.updated',
            $event instanceof LocationDeleted => 'inventory.location.deleted',
            $event instanceof StockChanged => 'inventory.stock.changed',
            $event instanceof StockThresholdChanged => 'inventory.stock.threshold_changed',
            $event instanceof StockTransferred => 'inventory.stock.transferred',
            $event instanceof StockTakeStatusChanged => 'inventory.stocktake.'.$event->status->value,
        };
    }

    private function subjectType(LocationCreated|LocationUpdated|LocationDeleted|StockChanged|StockThresholdChanged|StockTransferred|StockTakeStatusChanged $event): string
    {
        return match (true) {
            $event instanceof StockChanged => 'inventory_stock_movement',
            $event instanceof StockThresholdChanged => 'inventory_stock_threshold',
            $event instanceof StockTransferred => 'inventory_stock_transfer',
            $event instanceof StockTakeStatusChanged => 'inventory_stock_take',
            default => 'inventory_location',
        };
    }

    private function subjectId(LocationCreated|LocationUpdated|LocationDeleted|StockChanged|StockThresholdChanged|StockTransferred|StockTakeStatusChanged $event): int
    {
        return match (true) {
            $event instanceof StockChanged => $event->movementId,
            $event instanceof StockThresholdChanged => $event->thresholdId,
            $event instanceof StockTransferred => $event->transferId,
            $event instanceof StockTakeStatusChanged => $event->stockTakeId,
            default => $event->locationId,
        };
    }
}
