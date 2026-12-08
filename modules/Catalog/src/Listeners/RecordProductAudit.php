<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Listeners;

use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductRestored;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Events\ProductVariantCreated;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Events\ProductVariantUpdated;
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

    public function handle(
        ProductCreated|ProductUpdated|ProductDeleted|ProductArchived|ProductRestored|ProductVariantCreated|ProductVariantUpdated|ProductVariantDeleted $event,
    ): void {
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

    private function action(
        ProductCreated|ProductUpdated|ProductDeleted|ProductArchived|ProductRestored|ProductVariantCreated|ProductVariantUpdated|ProductVariantDeleted $event,
    ): string {
        return match (true) {
            $event instanceof ProductCreated => 'catalog.product.created',
            $event instanceof ProductUpdated => 'catalog.product.updated',
            $event instanceof ProductDeleted => 'catalog.product.deleted',
            $event instanceof ProductArchived => 'catalog.product.archived',
            $event instanceof ProductRestored => 'catalog.product.restored',
            $event instanceof ProductVariantCreated => 'catalog.product_variant.created',
            $event instanceof ProductVariantUpdated => 'catalog.product_variant.updated',
            $event instanceof ProductVariantDeleted => 'catalog.product_variant.deleted',
        };
    }

    private function subjectType(
        ProductCreated|ProductUpdated|ProductDeleted|ProductArchived|ProductRestored|ProductVariantCreated|ProductVariantUpdated|ProductVariantDeleted $event,
    ): string {
        return match (true) {
            $event instanceof ProductVariantCreated,
            $event instanceof ProductVariantUpdated,
            $event instanceof ProductVariantDeleted => 'catalog_product_variant',
            default => 'catalog_product',
        };
    }

    private function subjectId(
        ProductCreated|ProductUpdated|ProductDeleted|ProductArchived|ProductRestored|ProductVariantCreated|ProductVariantUpdated|ProductVariantDeleted $event,
    ): int {
        return match (true) {
            $event instanceof ProductVariantCreated,
            $event instanceof ProductVariantUpdated,
            $event instanceof ProductVariantDeleted => $event->variantId,
            default => $event->productId,
        };
    }
}
