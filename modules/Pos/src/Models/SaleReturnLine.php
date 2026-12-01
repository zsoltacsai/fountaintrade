<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Pos\Contracts\SaleReturnLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $return_id
 * @property int $sale_line_id
 * @property int|null $product_id
 * @property string $description
 * @property string $quantity
 * @property int $unit_price_net
 * @property int $vat_rate_basis_points
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 */
#[Fillable([
    'return_id',
    'sale_line_id',
    'product_id',
    'description',
    'quantity',
    'unit_price_net',
    'vat_rate_basis_points',
    'net_total',
    'vat_total',
    'gross_total',
])]
final class SaleReturnLine extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_return_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_net' => 'integer',
            'vat_rate_basis_points' => 'integer',
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
        ];
    }

    public function toData(): SaleReturnLineData
    {
        return new SaleReturnLineData(
            id: $this->id,
            saleLineId: $this->sale_line_id,
            productId: $this->product_id,
            description: $this->description,
            quantity: $this->quantity,
            unitPriceNet: $this->unit_price_net,
            vatRateBasisPoints: $this->vat_rate_basis_points,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
        );
    }
}
