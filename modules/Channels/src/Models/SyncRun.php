<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $connection_id
 * @property string $stream
 * @property string $trigger
 * @property string $status
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int $items_total
 * @property int $items_ok
 * @property int $items_failed
 * @property string|null $cursor
 * @property string|null $error_code
 * @property array<string, int>|null $summary
 * @property int|null $created_by
 * @property CarbonImmutable|null $updated_at
 */
final class SyncRun extends Model
{
    use BelongsToTenant;

    public const string STREAM_LINK = 'link';

    public const string RUNNING = 'running';

    public const string READY = 'ready';

    public const string CLOSED = 'closed';

    public const string CANCELLED = 'cancelled';

    public const string FAILED = 'failed';

    protected $table = 'channels_sync_runs';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'summary' => 'array',
            'items_total' => 'integer',
            'items_ok' => 'integer',
            'items_failed' => 'integer',
        ];
    }
}
