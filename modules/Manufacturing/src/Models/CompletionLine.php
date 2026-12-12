<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $completion_id
 * @property string $kind
 * @property int $product_id
 * @property string $quantity
 * @property int|null $order_component_id
 * @property int $stock_movement_id
 * @property bool $substitute
 * @property string|null $equivalent_quantity
 */
#[Fillable(['completion_id', 'kind', 'product_id', 'quantity', 'order_component_id', 'stock_movement_id', 'substitute', 'equivalent_quantity'])]
final class CompletionLine extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_completion_lines';

    protected static function booted(): void
    {
        self::updating(static fn (): bool => false);
        self::deleting(static fn (): bool => false);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completion_id' => 'integer',
            'product_id' => 'integer',
            'quantity' => 'decimal:3',
            'order_component_id' => 'integer',
            'stock_movement_id' => 'integer',
            'substitute' => 'boolean',
            'equivalent_quantity' => 'decimal:3',
        ];
    }

    /**
     * @return HasMany<CompletionLineLot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(CompletionLineLot::class, 'completion_line_id')->orderBy('id');
    }
}
