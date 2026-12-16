<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Settings;

final readonly class ManufacturingSettingsData
{
    public function __construct(
        public ManufacturingMode $mode,
        public ?int $defaultLocationId,
        public int $overCompletionBasisPoints,
        public int $laborRatePerHour = 0,
        public int $overheadRatePerHour = 0,
        public bool $allowNegativeStock = false,
    ) {}

    public static function defaults(): self
    {
        return new self(ManufacturingMode::Simple, null, 0);
    }
}
