<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $source
 * @property string $currency
 * @property CarbonImmutable $rate_date
 * @property string $rate
 */
#[Fillable(['source', 'currency', 'rate_date', 'rate'])]
final class ExchangeRate extends Model
{
    protected $table = 'invoicinghu_exchange_rates';

    protected function casts(): array
    {
        return [
            'rate_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
