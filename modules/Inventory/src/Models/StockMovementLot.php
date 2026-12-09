<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $movement_id
 * @property int $lot_id
 * @property string $quantity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read StockLot|null $lot
 */
#[Fillable(['movement_id', 'lot_id', 'quantity'])]
final class StockMovementLot extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_movement_lots';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<StockLot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'lot_id');
    }

    public function toQuantity(): StockLotQuantity
    {
        return new StockLotQuantity(
            lotNumber: $this->lot->lot_number ?? '',
            expiresOn: $this->lot?->expires_on?->format('Y-m-d'),
            quantity: $this->quantity,
        );
    }
}
