<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

final readonly class BomSubstituteData
{
    public function __construct(
        public int $productId,
        public string $ratio,
        public int $priority,
    ) {}
}
