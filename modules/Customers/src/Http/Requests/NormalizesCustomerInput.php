<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Http\Requests;

use FountainTrade\Customers\Services\CustomerInputNormalizer;

trait NormalizesCustomerInput
{
    protected function prepareForValidation(): void
    {
        $this->merge(app(CustomerInputNormalizer::class)->normalize($this->all()));
    }
}
