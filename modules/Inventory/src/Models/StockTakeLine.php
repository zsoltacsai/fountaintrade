<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $stock_take_id
 * @property int $product_id
 * @property string $expected_quantity
 * @property string $counted_quantity
 * @property string|null $applied_variance
 * @property int|null $movement_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['stock_take_id', 'product_id', 'expected_quantity', 'counted_quantity', 'applied_variance', 'movement_id'])]
final class StockTakeLine extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_take_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_quantity' => 'decimal:3',
            'counted_quantity' => 'decimal:3',
            'applied_variance' => 'decimal:3',
        ];
    }
}
