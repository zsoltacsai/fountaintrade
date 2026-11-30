<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Events\StockChanged;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordInventoryAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(LocationCreated|LocationUpdated|LocationDeleted|StockChanged $event): void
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

    private function action(LocationCreated|LocationUpdated|LocationDeleted|StockChanged $event): string
    {
        return match (true) {
            $event instanceof LocationCreated => 'inventory.location.created',
            $event instanceof LocationUpdated => 'inventory.location.updated',
            $event instanceof LocationDeleted => 'inventory.location.deleted',
            $event instanceof StockChanged => 'inventory.stock.changed',
        };
    }

    private function subjectType(LocationCreated|LocationUpdated|LocationDeleted|StockChanged $event): string
    {
        return $event instanceof StockChanged ? 'inventory_stock_movement' : 'inventory_location';
    }

    private function subjectId(LocationCreated|LocationUpdated|LocationDeleted|StockChanged $event): int
    {
        return $event instanceof StockChanged ? $event->movementId : $event->locationId;
    }
}
