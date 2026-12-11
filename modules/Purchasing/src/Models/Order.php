<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $number
 * @property OrderStatus $status
 * @property int|null $supplier_id
 * @property string|null $supplier_name
 * @property int $location_id
 * @property string $currency_code
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property CarbonImmutable|null $expected_on
 * @property string|null $note
 * @property int|null $actor_id
 * @property CarbonImmutable|null $placed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property string|null $close_reason
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, OrderLine> $lines
 */
#[Fillable([
    'number',
    'status',
    'supplier_id',
    'supplier_name',
    'location_id',
    'currency_code',
    'net_total',
    'vat_total',
    'gross_total',
    'expected_on',
    'note',
    'actor_id',
    'placed_at',
    'cancelled_at',
    'closed_at',
    'closed_by',
    'close_reason',
])]
final class Order extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_orders';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => OrderStatus::class,
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'expected_on' => 'immutable_date',
            'placed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_id')->orderBy('id');
    }
}
