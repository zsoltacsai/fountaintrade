<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Services\BomInput;
use FountainTrade\Manufacturing\Services\BomLineInput;
use FountainTrade\Manufacturing\Services\BomOutputInput;
use FountainTrade\Manufacturing\Services\BomSubstituteInput;
use FountainTrade\Manufacturing\Support\Quantity;

final readonly class BomInputMapper
{
    public function __construct(private ProductCatalog $products) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function map(array $data, ?int $productId = null): BomInput
    {
        $lines = [];

        foreach ((array) ($data['lines'] ?? []) as $line) {
            $line = (array) $line;
            $substitutes = [];

            foreach ((array) ($line['substitutes'] ?? []) as $substitute) {
                $substitute = (array) $substitute;
                $substitutes[] = new BomSubstituteInput($this->productId((string) $substitute['sku']), (string) $substitute['ratio']);
            }

            $loss = $line['loss_percent'] ?? null;
            $lines[] = new BomLineInput(
                componentProductId: $this->productId((string) $line['component_sku']),
                quantity: (string) $line['quantity'],
                lossBasisPoints: $loss === null || $loss === '' ? 0 : Quantity::percentToBasisPoints((string) $loss),
                note: isset($line['note']) ? (string) $line['note'] : null,
                substitutes: $substitutes,
            );
        }

        $outputs = [];

        foreach ((array) ($data['outputs'] ?? []) as $output) {
            $output = (array) $output;
            $share = $output['cost_share_percent'] ?? null;
            $outputs[] = new BomOutputInput(
                $this->productId((string) $output['sku']),
                (string) $output['quantity'],
                $share === null || $share === '' ? 0 : Quantity::shareToBasisPoints((string) $share),
            );
        }

        return new BomInput(
            productId: $productId ?? $this->productId((string) $data['product_sku']),
            outputQuantity: (string) $data['output_quantity'],
            fulfilment: BomFulfilment::from((string) $data['fulfilment']),
            name: isset($data['name']) ? (string) $data['name'] : null,
            note: isset($data['note']) ? (string) $data['note'] : null,
            validFrom: isset($data['valid_from']) ? (string) $data['valid_from'] : null,
            validTo: isset($data['valid_to']) ? (string) $data['valid_to'] : null,
            lines: $lines,
            outputs: $outputs,
        );
    }

    private function productId(string $sku): int
    {
        $product = $this->products->findBySku(trim($sku));

        if ($product === null) {
            throw InvalidProduction::unknownProduct($sku);
        }

        return $product->id;
    }
}
