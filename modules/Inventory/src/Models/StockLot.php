<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockLotData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property int $product_id
 * @property string $lot_number
 * @property Carbon|null $expires_on
 * @property string $quantity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location_id', 'product_id', 'lot_number', 'expires_on', 'quantity'])]
final class StockLot extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_lots';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'quantity' => 'decimal:3',
        ];
    }

    public function toData(): StockLotData
    {
        return new StockLotData(
            id: $this->id,
            tenantId: $this->tenant_id,
            locationId: $this->location_id,
            productId: $this->product_id,
            lotNumber: $this->lot_number,
            expiresOn: $this->expires_on?->format('Y-m-d'),
            quantity: $this->quantity,
        );
    }
}
