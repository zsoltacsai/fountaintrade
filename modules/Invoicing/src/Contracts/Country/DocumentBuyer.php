<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;

final readonly class DocumentBuyer
{
    public function __construct(
        public string $name,
        public ?string $taxNumber,
        public ?string $euVatNumber,
        public ?BuyerTaxpayerStatus $taxpayerStatus,
        public string $countryCode,
        public ?string $postalCode,
        public ?string $city,
        public ?string $addressLine,
        public ?string $street,
        public ?string $houseNumber,
        public ?string $state = null,
    ) {}
}
