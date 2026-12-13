<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Routing;

final readonly class QualityCheckInput
{
    public function __construct(
        public string $operationKey,
        public string $inspectedQuantity,
        public string $acceptedQuantity,
        public string $rejectedQuantity,
        public ?int $completionId = null,
        public ?string $note = null,
    ) {}
}
