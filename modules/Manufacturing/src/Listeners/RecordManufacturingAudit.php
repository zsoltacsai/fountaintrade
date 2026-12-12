<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordManufacturingAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(ManufacturingSettingsChanged $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'manufacturing.settings.updated',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'manufacturing_settings',
                subjectId: $event->settingsId,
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
