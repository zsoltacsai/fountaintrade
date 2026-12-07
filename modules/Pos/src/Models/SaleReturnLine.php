<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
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
 * @property string|null $vat_rate_code
 * @property VatTreatment|null $vat_treatment
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property bool $is_manual
 */
#[Fillable([
    'return_id',
    'sale_line_id',
    'product_id',
    'description',
    'quantity',
    'unit_price_net',
    'vat_rate_basis_points',
    'vat_rate_code',
    'vat_treatment',
    'net_total',
    'vat_total',
    'gross_total',
    'is_manual',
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
            'vat_treatment' => VatTreatment::class,
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'is_manual' => 'boolean',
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
            vatRateCode: $this->vat_rate_code,
            vatTreatment: $this->vat_treatment,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            isManual: $this->is_manual,
        );
    }
}
