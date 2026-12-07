<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use Carbon\CarbonInterface;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\StockTakeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property StockTakeStatus $status
 * @property string|null $note
 * @property int|null $created_by
 * @property int|null $closed_by
 * @property CarbonInterface|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, StockTakeLine> $lines
 */
#[Fillable(['location_id', 'status', 'note', 'created_by', 'closed_by', 'closed_at'])]
final class StockTake extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_stock_takes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StockTakeStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockTakeLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTakeLine::class, 'stock_take_id')->orderBy('product_id');
    }
}
