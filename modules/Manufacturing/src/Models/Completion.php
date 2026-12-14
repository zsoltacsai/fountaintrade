<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int $sequence
 * @property string $type
 * @property int|null $reverses_id
 * @property string $good_quantity
 * @property string $scrap_quantity
 * @property string|null $lot_number
 * @property Carbon|null $expires_on
 * @property string $operation_key
 * @property string|null $request_fingerprint
 * @property string|null $reason
 * @property string|null $currency_code
 * @property int $material_cost
 * @property int $labor_cost
 * @property int $overhead_cost
 * @property int $by_product_credit
 * @property string|null $unit_cost
 * @property string $cost_source
 * @property int $cost_rule_version
 * @property bool $cost_incomplete
 * @property int|null $actor_id
 * @property Carbon $occurred_at
 */
#[Fillable(['order_id', 'sequence', 'type', 'reverses_id', 'good_quantity', 'scrap_quantity', 'lot_number', 'expires_on', 'operation_key', 'request_fingerprint', 'reason', 'currency_code', 'material_cost', 'labor_cost', 'overhead_cost', 'by_product_credit', 'unit_cost', 'cost_source', 'cost_rule_version', 'cost_incomplete', 'actor_id', 'occurred_at'])]
final class Completion extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_completions';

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
            'order_id' => 'integer',
            'sequence' => 'integer',
            'reverses_id' => 'integer',
            'good_quantity' => 'decimal:3',
            'scrap_quantity' => 'decimal:3',
            'expires_on' => 'date',
            'material_cost' => 'integer',
            'labor_cost' => 'integer',
            'overhead_cost' => 'integer',
            'by_product_credit' => 'integer',
            'cost_incomplete' => 'boolean',
            'cost_rule_version' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<CompletionLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CompletionLine::class, 'completion_id')->orderBy('id');
    }
}
