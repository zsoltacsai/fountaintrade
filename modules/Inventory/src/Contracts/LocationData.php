<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

final readonly class LocationData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $code,
        public string $name,
        public ?string $addressLine1,
        public ?string $addressLine2,
        public ?string $city,
        public ?string $postalCode,
        public bool $active,
    ) {}
}
