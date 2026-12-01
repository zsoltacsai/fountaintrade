<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Pos\Events\SaleCompleted;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordPosAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(SaleCompleted $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'pos.sale.completed',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'pos_sale',
                subjectId: $event->saleId,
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
