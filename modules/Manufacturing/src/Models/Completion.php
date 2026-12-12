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
 * @property string|null $reason
 * @property int|null $actor_id
 * @property Carbon $occurred_at
 */
#[Fillable(['order_id', 'sequence', 'type', 'reverses_id', 'good_quantity', 'scrap_quantity', 'lot_number', 'expires_on', 'operation_key', 'reason', 'actor_id', 'occurred_at'])]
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
