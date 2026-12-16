<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $supplier_id
 * @property string|null $supplier_name
 * @property int|null $order_id
 * @property int $location_id
 * @property string $currency_code
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property string|null $note
 * @property string|null $delivery_note_number
 * @property string|null $delivery_note_override_reason
 * @property string|null $idempotency_key
 * @property string|null $idempotency_hash
 * @property int|null $actor_id
 * @property CarbonImmutable $received_at
 * @property-read Collection<int, ReceiptLine> $lines
 * @property-read ReceiptReversal|null $reversal
 */
#[Fillable([
    'supplier_id',
    'supplier_name',
    'order_id',
    'location_id',
    'currency_code',
    'net_total',
    'vat_total',
    'gross_total',
    'note',
    'delivery_note_number',
    'delivery_note_override_reason',
    'idempotency_key',
    'idempotency_hash',
    'actor_id',
    'received_at',
])]
final class Receipt extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_receipts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'received_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<ReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class, 'receipt_id')->orderBy('id');
    }

    /**
     * @return HasOne<ReceiptReversal, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(ReceiptReversal::class, 'receipt_id');
    }

    public function toData(): PurchaseReceiptData
    {
        return new PurchaseReceiptData(
            id: $this->id,
            tenantId: $this->tenant_id,
            supplierId: $this->supplier_id,
            supplierName: $this->supplier_name,
            locationId: $this->location_id,
            currencyCode: $this->currency_code,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            note: $this->note,
            actorId: $this->actor_id,
            receivedAt: $this->received_at->toImmutable(),
            lines: array_values($this->lines
                ->map(static fn (ReceiptLine $line): PurchaseReceiptLineData => $line->toData())
                ->all()),
            orderId: $this->order_id,
            deliveryNoteNumber: $this->delivery_note_number,
            reversedAt: $this->relationLoaded('reversal') ? $this->reversal?->reversed_at->toImmutable() : null,
        );
    }
}
