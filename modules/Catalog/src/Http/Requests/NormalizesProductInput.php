<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductAttributeChecks;
use FountainTrade\Catalog\Services\ProductInputNormalizer;
use Illuminate\Validation\Validator;

trait NormalizesProductInput
{
    protected function prepareForValidation(): void
    {
        $this->merge(app(ProductInputNormalizer::class)->normalize($this->all()));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = $this->route('product');

            foreach (app(ProductAttributeChecks::class)->check($validator->getData(), $product instanceof Product ? $product : null) as $issue) {
                if (! $issue->warning) {
                    $validator->errors()->add($issue->field, $issue->message());
                }
            }
        });
    }
}
