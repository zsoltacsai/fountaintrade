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
 * @property CarbonImmutable $notified_at
 */
final class OwnDeadlineAlert extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_own_deadline_alerts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['notified_at' => 'immutable_datetime'];
    }
}
