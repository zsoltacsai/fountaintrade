<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int $product_id
 * @property string $description
 * @property string $quantity
 * @property string $received_quantity
 * @property int $unit_cost_net
 * @property int $vat_rate_basis_points
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 */
#[Fillable([
    'order_id',
    'product_id',
    'description',
    'quantity',
    'received_quantity',
    'unit_cost_net',
    'vat_rate_basis_points',
    'net_total',
    'vat_total',
    'gross_total',
])]
final class OrderLine extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_order_lines';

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
}
