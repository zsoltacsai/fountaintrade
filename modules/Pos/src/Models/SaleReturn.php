<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\ReturnType;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Contracts\SaleReturnLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $receipt_number
 * @property int $tenant_id
 * @property int $sale_id
 * @property int $location_id
 * @property ReturnType $type
 * @property PaymentMethod $refund_method
 * @property string $currency_code
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property int $rounding_total
 * @property string|null $reason
 * @property int|null $actor_id
 * @property Carbon $returned_at
 * @property string|null $client_uuid
 * @property int|null $device_id
 * @property int|null $device_sequence
 * @property Carbon|null $device_completed_at
 * @property list<string>|null $offline_flags
 * @property-read Sale $sale
 * @property-read Collection<int, SaleReturnLine> $lines
 */
#[Fillable([
    'sale_id',
    'receipt_number',
    'location_id',
    'type',
    'refund_method',
    'currency_code',
    'net_total',
    'vat_total',
    'gross_total',
    'rounding_total',
    'reason',
    'actor_id',
    'returned_at',
    'client_uuid',
    'device_id',
    'device_sequence',
    'device_completed_at',
    'offline_flags',
])]
final class SaleReturn extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_returns';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ReturnType::class,
            'refund_method' => PaymentMethod::class,
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'rounding_total' => 'integer',
            'returned_at' => 'immutable_datetime',
            'device_completed_at' => 'immutable_datetime',
            'offline_flags' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /**
     * @return HasMany<SaleReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleReturnLine::class, 'return_id')->orderBy('id');
    }

    public function toData(): SaleReturnData
    {
        return new SaleReturnData(
            id: $this->id,
            receiptNumber: $this->receipt_number,
            tenantId: $this->tenant_id,
            saleId: $this->sale_id,
            locationId: $this->location_id,
            type: $this->type,
            refundMethod: $this->refund_method,
            currencyCode: $this->currency_code,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            roundingTotal: $this->rounding_total,
            reason: $this->reason,
            actorId: $this->actor_id,
            returnedAt: $this->returned_at->toImmutable(),
            lines: array_values($this->lines
                ->map(static fn (SaleReturnLine $line): SaleReturnLineData => $line->toData())
                ->all()),
        );
    }
}
