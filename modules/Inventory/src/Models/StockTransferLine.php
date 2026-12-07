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
 * @property int $transfer_id
 * @property int $product_id
 * @property string $quantity
 * @property int $out_movement_id
 * @property int $in_movement_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['transfer_id', 'product_id', 'quantity', 'out_movement_id', 'in_movement_id'])]
final class StockTransferLine extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_transfer_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
        ];
    }
}
