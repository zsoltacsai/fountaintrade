<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

final readonly class ExternalCustomer
{
    public function __construct(
        public string $name,
        public string $source,
        public ?string $sourceReference = null,
        public CustomerType $type = CustomerType::PrivatePerson,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $taxNumber = null,
        public ?string $countryCode = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $addressLine = null,
    ) {}
}
