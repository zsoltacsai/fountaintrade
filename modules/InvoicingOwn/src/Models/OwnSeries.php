<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $prefix
 * @property string $pattern
 * @property int $sequence_width
 * @property int|null $year
 * @property int $next_sequence
 * @property CarbonImmutable|null $last_issued_date
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $opened_by
 */
final class OwnSeries extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_own_series';

    protected $fillable = [
        'prefix',
        'pattern',
        'sequence_width',
        'year',
        'next_sequence',
        'last_issued_date',
        'opened_at',
        'closed_at',
        'opened_by',
    ];

    protected static function booted(): void
    {
        self::updating(static function (self $series): void {
            if ($series->getOriginal('closed_at') !== null) {
                throw new LogicException('A closed own series cannot be changed or reopened.');
            }
        });
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    protected function casts(): array
    {
        return [
            'last_issued_date' => 'immutable_date',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }
}
