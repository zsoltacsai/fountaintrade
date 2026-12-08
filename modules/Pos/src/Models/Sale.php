<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $receipt_number
 * @property int $tenant_id
 * @property int $location_id
 * @property int|null $customer_id
 * @property string $currency_code
 * @property PaymentMethod $payment_method
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property int $paid_total
 * @property int $rounding_total
 * @property int $change_total
 * @property string|null $note
 * @property string|null $receipt_token
 * @property int|null $actor_id
 * @property Carbon $completed_at
 * @property string|null $client_uuid
 * @property int|null $device_id
 * @property int|null $device_sequence
 * @property Carbon|null $device_completed_at
 * @property list<string>|null $offline_flags
 * @property-read Collection<int, SaleLine> $lines
 * @property-read Collection<int, SaleReturn> $returns
 */
#[Fillable([
    'location_id',
    'receipt_number',
    'customer_id',
    'currency_code',
    'payment_method',
    'net_total',
    'vat_total',
    'gross_total',
    'paid_total',
    'rounding_total',
    'change_total',
    'note',
    'receipt_token',
    'actor_id',
    'completed_at',
    'client_uuid',
    'device_id',
    'device_sequence',
    'device_completed_at',
    'offline_flags',
])]
#[Hidden(['receipt_token'])]
final class Sale extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_sales';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'paid_total' => 'integer',
            'rounding_total' => 'integer',
            'change_total' => 'integer',
            'completed_at' => 'immutable_datetime',
            'device_completed_at' => 'immutable_datetime',
            'offline_flags' => 'array',
        ];
    }

    /**
     * @return HasMany<SaleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'sale_id')->orderBy('id');
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'sale_id')->orderByDesc('id');
    }

    public function toData(): SaleData
    {
        return new SaleData(
            id: $this->id,
            receiptNumber: $this->receipt_number,
            tenantId: $this->tenant_id,
            locationId: $this->location_id,
            customerId: $this->customer_id,
            currencyCode: $this->currency_code,
            paymentMethod: $this->payment_method,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            paidTotal: $this->paid_total,
            roundingTotal: $this->rounding_total,
            changeTotal: $this->change_total,
            note: $this->note,
            actorId: $this->actor_id,
            completedAt: $this->completed_at->toImmutable(),
            lines: array_values($this->lines
                ->map(static fn (SaleLine $line): SaleLineData => $line->toData())
                ->all()),
        );
    }
}
