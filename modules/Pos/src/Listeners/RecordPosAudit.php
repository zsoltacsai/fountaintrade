<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Pos\Events\DailyClosingCreated;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Events\SaleReturned;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordPosAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(SaleCompleted|SaleReturned|DailyClosingCreated $event): void
    {
        try {
            $entry = match (true) {
                $event instanceof SaleCompleted => new AuditEntry(
                    action: 'pos.sale.completed',
                    tenantId: $event->tenantId,
                    actorId: $event->actorId,
                    subjectType: 'pos_sale',
                    subjectId: $event->saleId,
                    context: $event->toAuditContext(),
                    occurredAt: $event->occurredAt,
                ),
                $event instanceof SaleReturned => new AuditEntry(
                    action: 'pos.sale.returned',
                    tenantId: $event->tenantId,
                    actorId: $event->actorId,
                    subjectType: 'pos_return',
                    subjectId: $event->returnId,
                    context: $event->toAuditContext(),
                    occurredAt: $event->occurredAt,
                ),
                $event instanceof DailyClosingCreated => new AuditEntry(
                    action: 'pos.closing.created',
                    tenantId: $event->tenantId,
                    actorId: $event->actorId,
                    subjectType: 'pos_daily_closing',
                    subjectId: $event->closingId,
                    context: $event->toAuditContext(),
                    occurredAt: $event->occurredAt,
                ),
            };

            $this->audit->record($entry);
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }
}
