<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $receipt_id
 * @property int|null $order_line_id
 * @property int $product_id
 * @property string $description
 * @property string $quantity
 * @property int $unit_cost_net
 * @property int $vat_rate_basis_points
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 */
#[Fillable([
    'receipt_id',
    'order_line_id',
    'product_id',
    'description',
    'quantity',
    'unit_cost_net',
    'vat_rate_basis_points',
    'net_total',
    'vat_total',
    'gross_total',
])]
final class ReceiptLine extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_receipt_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_cost_net' => 'integer',
            'vat_rate_basis_points' => 'integer',
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
        ];
    }

    public function toData(): PurchaseReceiptLineData
    {
        return new PurchaseReceiptLineData(
            id: $this->id,
            productId: $this->product_id,
            description: $this->description,
            quantity: $this->quantity,
            unitCostNet: $this->unit_cost_net,
            vatRateBasisPoints: $this->vat_rate_basis_points,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            orderLineId: $this->order_line_id,
        );
    }
}
