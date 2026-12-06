<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Services\ProductInputNormalizer;

trait NormalizesProductInput
{
    protected function prepareForValidation(): void
    {
        $this->merge(app(ProductInputNormalizer::class)->normalize($this->all()));
    }
}
