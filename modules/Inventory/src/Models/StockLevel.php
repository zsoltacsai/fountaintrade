<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockLevelData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property int $product_id
 * @property string $quantity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location_id', 'product_id', 'quantity'])]
final class StockLevel extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_levels';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
        ];
    }

    public function toData(): StockLevelData
    {
        return new StockLevelData(
            tenantId: $this->tenant_id,
            locationId: $this->location_id,
            productId: $this->product_id,
            quantity: $this->quantity,
            updatedAt: $this->updated_at?->toImmutable(),
        );
    }
}
