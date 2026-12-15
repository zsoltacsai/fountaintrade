<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashSessionData;
use FountainTrade\Cash\Contracts\CashSessionStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $register_id
 * @property CashSessionStatus $status
 * @property int $opening_float
 * @property int $expected_cash
 * @property int|null $counted_cash
 * @property int|null $difference
 * @property string|null $closing_note
 * @property int|null $opened_by
 * @property CarbonImmutable $opened_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $closed_at
 */
#[Fillable([
    'register_id',
    'status',
    'opening_float',
    'expected_cash',
    'counted_cash',
    'difference',
    'closing_note',
    'opened_by',
    'opened_at',
    'closed_by',
    'closed_at',
])]
final class CashSession extends Model
{
    use BelongsToTenant;

    protected $table = 'cash_sessions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CashSessionStatus::class,
            'opening_float' => 'integer',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
            'difference' => 'integer',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class, 'session_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<CashRegister, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'register_id');
    }

    public function toData(): CashSessionData
    {
        return new CashSessionData(
            id: $this->id,
            tenantId: $this->tenant_id,
            registerId: $this->register_id,
            status: $this->status,
            openingFloat: $this->opening_float,
            expectedCash: $this->expected_cash,
            countedCash: $this->counted_cash,
            difference: $this->difference,
            openedBy: $this->opened_by,
            openedAt: $this->opened_at->toImmutable(),
            closedBy: $this->closed_by,
            closedAt: $this->closed_at?->toImmutable(),
        );
    }
}
