<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordManufacturingAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(ManufacturingSettingsChanged|BomChanged $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $event instanceof BomChanged ? 'manufacturing.bom.'.$event->action : 'manufacturing.settings.updated',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: $event instanceof BomChanged ? 'manufacturing_bom' : 'manufacturing_settings',
                subjectId: $event instanceof BomChanged ? $event->bomId : $event->settingsId,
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
