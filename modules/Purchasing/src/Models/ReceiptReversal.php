<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $receipt_id
 * @property string|null $reason
 * @property int|null $actor_id
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property CarbonImmutable $reversed_at
 */
#[Fillable([
    'receipt_id',
    'reason',
    'actor_id',
    'net_total',
    'vat_total',
    'gross_total',
    'reversed_at',
])]
final class ReceiptReversal extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_receipt_reversals';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
            'reversed_at' => 'immutable_datetime',
        ];
    }
}
