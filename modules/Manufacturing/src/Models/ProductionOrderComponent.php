<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\ProductionOrderComponentData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int $line_no
 * @property int $component_product_id
 * @property string $required_quantity
 * @property string $consumed_quantity
 * @property int $loss_basis_points
 * @property int|null $bom_line_id
 */
#[Fillable(['order_id', 'line_no', 'component_product_id', 'required_quantity', 'consumed_quantity', 'loss_basis_points', 'bom_line_id'])]
final class ProductionOrderComponent extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_order_components';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'component_product_id' => 'integer',
            'required_quantity' => 'decimal:3',
            'consumed_quantity' => 'decimal:3',
            'loss_basis_points' => 'integer',
            'bom_line_id' => 'integer',
        ];
    }

    public function toData(): ProductionOrderComponentData
    {
        return new ProductionOrderComponentData($this->component_product_id, $this->required_quantity, $this->consumed_quantity, $this->loss_basis_points);
    }
}
