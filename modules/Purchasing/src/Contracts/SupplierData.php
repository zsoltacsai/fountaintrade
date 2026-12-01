<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

final readonly class SupplierData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $name,
        public ?string $taxNumber,
        public ?string $email,
        public ?string $phone,
        public ?string $countryCode,
        public ?string $postalCode,
        public ?string $city,
        public ?string $addressLine,
        public ?string $notes,
        public bool $active,
    ) {}
}
