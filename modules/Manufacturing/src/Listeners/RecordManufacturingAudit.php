<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Events\ProductionCompleted;
use FountainTrade\Manufacturing\Events\ProductionOrderChanged;
use FountainTrade\Manufacturing\Events\ProductionReversed;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordManufacturingAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(ManufacturingSettingsChanged|BomChanged|ProductionOrderChanged|ProductionCompleted|ProductionReversed $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: match (true) {
                    $event instanceof BomChanged => 'manufacturing.bom.'.$event->action,
                    $event instanceof ProductionOrderChanged => 'manufacturing.order.'.$event->action,
                    $event instanceof ProductionCompleted => 'manufacturing.completion.created',
                    $event instanceof ProductionReversed => 'manufacturing.completion.reversed',
                    default => 'manufacturing.settings.updated',
                },
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: match (true) {
                    $event instanceof BomChanged => 'manufacturing_bom',
                    $event instanceof ProductionOrderChanged => 'manufacturing_order',
                    $event instanceof ProductionCompleted, $event instanceof ProductionReversed => 'manufacturing_completion',
                    default => 'manufacturing_settings',
                },
                subjectId: match (true) {
                    $event instanceof BomChanged => $event->bomId,
                    $event instanceof ProductionOrderChanged => $event->orderId,
                    $event instanceof ProductionCompleted, $event instanceof ProductionReversed => $event->completionId,
                    default => $event->settingsId,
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
}
