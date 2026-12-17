<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateBasis;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property ExchangeRateBasis $basis
 * @property CarbonImmutable|null $notified_on
 * @property int|null $declared_by
 * @property CarbonImmutable $declared_at
 */
#[Fillable(['basis', 'notified_on', 'declared_by', 'declared_at'])]
final class ExchangeRateSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicinghu_exchange_rate_settings';

    protected function casts(): array
    {
        return [
            'basis' => ExchangeRateBasis::class,
            'notified_on' => 'immutable_date',
            'declared_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
