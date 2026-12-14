<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\ProductionOrderComponentData;
use FountainTrade\Manufacturing\Contracts\ProductionOrderData;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $number
 * @property ProductionOrderStatus $status
 * @property int $product_id
 * @property int|null $bom_id
 * @property int|null $bom_version
 * @property int $location_id
 * @property string $planned_quantity
 * @property string $completed_quantity
 * @property string $scrapped_quantity
 * @property Carbon|null $due_on
 * @property string|null $note
 * @property string|null $close_reason
 * @property string|null $currency_code
 * @property int $material_cost
 * @property int $labor_cost
 * @property int $overhead_cost
 * @property int $by_product_credit
 * @property bool $cost_incomplete
 * @property int|null $labor_rate_snapshot
 * @property int|null $overhead_rate_snapshot
 * @property int|null $actor_id
 * @property Carbon|null $released_at
 * @property Carbon|null $started_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $created_at
 */
#[Fillable(['number', 'status', 'product_id', 'bom_id', 'bom_version', 'location_id', 'planned_quantity', 'completed_quantity', 'scrapped_quantity', 'due_on', 'note', 'close_reason', 'currency_code', 'material_cost', 'labor_cost', 'overhead_cost', 'by_product_credit', 'cost_incomplete', 'labor_rate_snapshot', 'overhead_rate_snapshot', 'actor_id', 'released_at', 'started_at', 'closed_at', 'cancelled_at'])]
final class ProductionOrder extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_orders';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => ProductionOrderStatus::class,
            'product_id' => 'integer',
            'bom_id' => 'integer',
            'bom_version' => 'integer',
            'location_id' => 'integer',
            'planned_quantity' => 'decimal:3',
            'completed_quantity' => 'decimal:3',
            'material_cost' => 'integer',
            'labor_cost' => 'integer',
            'overhead_cost' => 'integer',
            'by_product_credit' => 'integer',
            'cost_incomplete' => 'boolean',
            'labor_rate_snapshot' => 'integer',
            'overhead_rate_snapshot' => 'integer',
            'scrapped_quantity' => 'decimal:3',
            'due_on' => 'date',
            'released_at' => 'datetime',
            'started_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ProductionOrderComponent, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(ProductionOrderComponent::class, 'order_id')->orderBy('line_no');
    }

    public static function label(int $number): string
    {
        return sprintf('GY-%06d', $number);
    }

    public function toData(): ProductionOrderData
    {
        $this->loadMissing('components');

        return new ProductionOrderData(
            id: $this->id,
            tenantId: $this->tenant_id,
            number: $this->number,
            status: $this->status,
            productId: $this->product_id,
            bomId: $this->bom_id,
            bomVersion: $this->bom_version,
            locationId: $this->location_id,
            plannedQuantity: $this->planned_quantity,
            completedQuantity: $this->completed_quantity,
            scrappedQuantity: $this->scrapped_quantity,
            dueOn: $this->due_on?->toDateString(),
            components: array_values($this->components->map(static fn (ProductionOrderComponent $component): ProductionOrderComponentData => $component->toData())->all()),
        );
    }
}
