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
 * @property int $location_id
 * @property int $product_id
 * @property string $min_quantity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location_id', 'product_id', 'min_quantity'])]
final class StockThreshold extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_thresholds';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_quantity' => 'decimal:3',
        ];
    }
}
