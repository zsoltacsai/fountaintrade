<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $run_id
 * @property string $environment
 * @property string $initiated_by
 * @property CarbonImmutable $window_from
 * @property CarbonImmutable $window_to
 * @property string $status
 * @property int $pages
 * @property int $digests
 * @property int $stored
 * @property int $updated
 * @property int $failed_invoices
 * @property string|null $error_code
 * @property CarbonImmutable|null $next_start
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['run_id', 'environment', 'initiated_by', 'window_from', 'window_to', 'status', 'pages', 'digests', 'stored', 'updated', 'failed_invoices', 'error_code', 'next_start', 'started_at', 'finished_at'])]
final class IncomingSyncRun extends Model
{
    use BelongsToTenant;

    public const string RUNNING = 'running';

    public const string OK = 'ok';

    public const string FAILED = 'failed';

    public const string SUPERSEDED = 'superseded';

    protected $table = 'invoicinghu_incoming_sync_runs';

    protected function casts(): array
    {
        return [
            'window_from' => 'immutable_date',
            'window_to' => 'immutable_date',
            'next_start' => 'immutable_date',
            'pages' => 'integer',
            'digests' => 'integer',
            'stored' => 'integer',
            'updated' => 'integer',
            'failed_invoices' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
