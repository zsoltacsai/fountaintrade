<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class ProductionOrderData
{
    /**
     * @param  list<ProductionOrderComponentData>  $components
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $number,
        public ProductionOrderStatus $status,
        public int $productId,
        public ?int $bomId,
        public ?int $bomVersion,
        public int $locationId,
        public string $plannedQuantity,
        public string $completedQuantity,
        public string $scrappedQuantity,
        public ?string $dueOn,
        public array $components = [],
    ) {}
}
