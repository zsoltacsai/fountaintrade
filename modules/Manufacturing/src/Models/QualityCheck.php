<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int|null $completion_id
 * @property string $inspected_quantity
 * @property string $accepted_quantity
 * @property string $rejected_quantity
 * @property string|null $note
 * @property string $operation_key
 * @property int|null $actor_id
 * @property Carbon $occurred_at
 */
#[Fillable(['order_id', 'completion_id', 'inspected_quantity', 'accepted_quantity', 'rejected_quantity', 'note', 'operation_key', 'actor_id', 'occurred_at'])]
final class QualityCheck extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_quality_checks';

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
            'completion_id' => 'integer',
            'inspected_quantity' => 'decimal:3',
            'accepted_quantity' => 'decimal:3',
            'rejected_quantity' => 'decimal:3',
            'actor_id' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }
}
