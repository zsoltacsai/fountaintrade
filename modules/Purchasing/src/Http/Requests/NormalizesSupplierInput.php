<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use FountainTrade\Purchasing\Services\SupplierInputNormalizer;

trait NormalizesSupplierInput
{
    protected function prepareForValidation(): void
    {
        $this->merge(app(SupplierInputNormalizer::class)->normalize($this->all()));
    }
}
