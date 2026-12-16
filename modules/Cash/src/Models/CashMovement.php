<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashMovementData;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $session_id
 * @property CashMovementType $type
 * @property int $amount
 * @property string|null $reference
 * @property string|null $operation_key
 * @property string|null $note
 * @property int|null $actor_id
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['session_id', 'type', 'amount', 'reference', 'operation_key', 'note', 'actor_id', 'occurred_at'])]
final class CashMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'cash_movements';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CashMovementType::class,
            'amount' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'session_id');
    }

    public function toData(string $currencyCode): CashMovementData
    {
        return new CashMovementData(
            id: $this->id,
            tenantId: $this->tenant_id,
            sessionId: $this->session_id,
            type: $this->type,
            amount: $this->amount,
            currencyCode: $currencyCode,
            reference: $this->reference,
            note: $this->note,
            actorId: $this->actor_id,
            occurredAt: $this->occurred_at->toImmutable(),
        );
    }
}
