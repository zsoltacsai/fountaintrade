<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location_id', 'product_id', 'quantity', 'reason', 'note', 'actor_id'])]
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
        ];
    }

    public function toData(): StockMovementData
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
        );
    }
}
