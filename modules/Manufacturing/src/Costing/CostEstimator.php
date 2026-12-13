<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Support\ByProductQuantity;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\Requirement;
use Illuminate\Support\Facades\Gate;

final readonly class CostEstimator
{
    public const string PERMISSION = 'manufacturing.costs.view';

    public function __construct(private CostCalculator $calculator, private ModuleGate $gate) {}

    public function estimate(Bom $bom, int $outputMillis): CostBreakdown
    {
        $this->gate->assert(CostCalculator::FLAG);
        Gate::authorize(self::PERMISSION);

        $bom->loadMissing('lines', 'outputs');
        $bomOutput = Quantity::toMillis($bom->output_quantity);
        $consumption = [];

        foreach ($bom->lines as $line) {
            $consumption[] = [
                'product_id' => $line->component_product_id,
                'quantity' => Requirement::grossMillis(Quantity::toMillis($line->quantity), $outputMillis, $bomOutput, $line->loss_basis_points),
            ];
        }

        $byProducts = [];

        foreach ($bom->outputs as $output) {
            $quantity = ByProductQuantity::cumulativeMillis($output, $bom, $outputMillis);

            if ($quantity > 0) {
                $byProducts[$output->product_id] = $quantity;
            }
        }

        return $this->calculator->forCompletion($bom, $consumption, $byProducts, $outputMillis, 0);
    }
}
