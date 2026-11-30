<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

final readonly class CustomerData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $name,
        public CustomerType $type,
        public ?string $email,
        public ?string $phone,
        public ?string $taxNumber,
        public ?string $countryCode,
        public ?string $postalCode,
        public ?string $city,
        public ?string $addressLine,
        public ?string $notes,
        public bool $active,
    ) {}
}
