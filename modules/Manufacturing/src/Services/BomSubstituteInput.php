<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

final readonly class BomSubstituteInput
{
    public function __construct(public int $productId, public string $ratio) {}
}
