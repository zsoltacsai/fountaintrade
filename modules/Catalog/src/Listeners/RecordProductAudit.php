<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Listeners;

use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordProductAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(ProductCreated|ProductUpdated|ProductDeleted $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'catalog_product',
                subjectId: $event->productId,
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

    private function action(ProductCreated|ProductUpdated|ProductDeleted $event): string
    {
        return match (true) {
            $event instanceof ProductCreated => 'catalog.product.created',
            $event instanceof ProductUpdated => 'catalog.product.updated',
            $event instanceof ProductDeleted => 'catalog.product.deleted',
        };
    }
}
