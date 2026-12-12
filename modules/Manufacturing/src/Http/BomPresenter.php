<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Manufacturing\Contracts\BomData;
use FountainTrade\Manufacturing\Contracts\BomLineData;
use FountainTrade\Manufacturing\Contracts\BomOutputData;
use FountainTrade\Manufacturing\Contracts\BomSubstituteData;

final readonly class BomPresenter
{
    public function __construct(private ProductCatalog $products) {}

    /**
     * @param  list<BomData>  $boms
     * @return array<int, array<string, mixed>>
     */
    public function productsFor(array $boms): array
    {
        $ids = [];

        foreach ($boms as $bom) {
            $ids[] = $bom->productId;

            foreach ($bom->outputs as $output) {
                $ids[] = $output->productId;
            }

            foreach ($bom->lines as $line) {
                $ids[] = $line->componentProductId;

                foreach ($line->substitutes as $substitute) {
                    $ids[] = $substitute->productId;
                }
            }
        }

        $found = $this->products->findMany(array_values(array_unique($ids)));
        $map = [];

        foreach ($found as $id => $product) {
            $map[$id] = ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit, 'archived' => $product->archived];
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, mixed>
     */
    public function present(BomData $bom, array $products, bool $withCosts = false): array
    {
        return ($withCosts ? [
            'labor_minutes' => $bom->laborMinutes,
            'labor_cost_fixed' => $bom->laborCostFixed,
            'overhead_cost_fixed' => $bom->overheadCostFixed,
        ] : []) + [
            'id' => $bom->id,
            'product' => $products[$bom->productId] ?? ['id' => $bom->productId, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
            'version' => $bom->version,
            'status' => $bom->status->value,
            'status_label' => $bom->status->label(),
            'name' => $bom->name,
            'output_quantity' => $bom->outputQuantity,
            'valid_from' => $bom->validFrom,
            'valid_to' => $bom->validTo,
            'fulfilment' => $bom->fulfilment->value,
            'note' => $bom->note,
            'outputs' => array_map(fn (BomOutputData $output): array => [
                'product' => $products[$output->productId] ?? ['id' => $output->productId, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
                'quantity' => $output->quantity,
                'cost_share_percent' => $this->percent($output->costShareBasisPoints),
            ], $bom->outputs),
            'has_archived_component' => $this->hasArchivedComponent($bom, $products),
            'lines' => array_map(fn (BomLineData $line): array => [
                'id' => $line->id,
                'line_no' => $line->lineNo,
                'component' => $products[$line->componentProductId] ?? ['id' => $line->componentProductId, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
                'quantity' => $line->quantity,
                'loss_percent' => $this->percent($line->lossBasisPoints),
                'note' => $line->note,
                'substitutes' => array_map(fn (BomSubstituteData $substitute): array => [
                    'product' => $products[$substitute->productId] ?? ['id' => $substitute->productId, 'sku' => null, 'name' => null, 'unit' => null, 'archived' => false],
                    'ratio' => $substitute->ratio,
                    'priority' => $substitute->priority,
                ], $line->substitutes),
            ], $bom->lines),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     */
    private function hasArchivedComponent(BomData $bom, array $products): bool
    {
        foreach ($bom->lines as $line) {
            if ((bool) ($products[$line->componentProductId]['archived'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    private function percent(int $basisPoints): string
    {
        return sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
    }
}
