<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property int $product_id
 * @property string $quantity
 * @property StockMovementReason $reason
 * @property string|null $note
 * @property int|null $actor_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property bool $resulted_negative
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location_id', 'product_id', 'quantity', 'reason', 'note', 'actor_id', 'source_type', 'source_id', 'resulted_negative'])]
final class StockMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_movements';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'reason' => StockMovementReason::class,
            'resulted_negative' => 'boolean',
        ];
    }

    /**
     * @return HasMany<StockMovementLot, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(StockMovementLot::class, 'movement_id');
    }

    /**
     * @param  list<StockLotQuantity>|null  $lots
     */
    public function toData(?array $lots = null): StockMovementData
    {
        return new StockMovementData(
            id: $this->id,
            tenantId: $this->tenant_id,
            locationId: $this->location_id,
            productId: $this->product_id,
            quantity: $this->quantity,
            reason: $this->reason,
            note: $this->note,
            actorId: $this->actor_id,
            occurredAt: ($this->created_at ?? now())->toImmutable(),
            lots: $lots ?? ($this->relationLoaded('allocations')
                ? array_values($this->allocations->map(static fn (StockMovementLot $allocation): StockLotQuantity => $allocation->toQuantity())->all())
                : []),
            sourceType: $this->source_type,
            sourceId: $this->source_id,
            resultedNegative: (bool) $this->resulted_negative,
        );
    }
}
