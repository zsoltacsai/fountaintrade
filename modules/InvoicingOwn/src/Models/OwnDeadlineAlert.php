<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $report_id
 * @property string $level
 * @property CarbonImmutable $clock_started_at
 * @property list<int>|null $delivered_to
 * @property CarbonImmutable|null $completed_at
 */
final class OwnDeadlineAlert extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_own_deadline_alerts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'clock_started_at' => 'immutable_datetime',
            'delivered_to' => 'array',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
