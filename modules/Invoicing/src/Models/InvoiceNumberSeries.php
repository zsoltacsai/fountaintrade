<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $series_year
 * @property string $prefix
 * @property int $last_number
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['series_year', 'prefix', 'last_number'])]
final class InvoiceNumberSeries extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_number_series';

    protected function casts(): array
    {
        return [
            'series_year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
