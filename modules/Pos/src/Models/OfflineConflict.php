<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Pos\Offline\ConflictKind;
use FountainTrade\Pos\Offline\ConflictReason;
use FountainTrade\Pos\Offline\ConflictStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $device_id
 * @property int $location_id
 * @property ConflictKind $kind
 * @property string $client_uuid
 * @property int|null $device_sequence
 * @property ConflictReason $reason
 * @property string|null $detail
 * @property array<string, mixed> $payload
 * @property ConflictStatus $status
 * @property int|null $sale_id
 * @property int|null $return_id
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 * @property Carbon $created_at
 * @property-read Device $device
 */
#[Fillable([
    'device_id',
    'location_id',
    'kind',
    'client_uuid',
    'device_sequence',
    'reason',
    'detail',
    'payload',
    'status',
    'sale_id',
    'return_id',
    'resolved_by',
    'resolved_at',
    'resolution_note',
])]
final class OfflineConflict extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_offline_conflicts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ConflictKind::class,
            'reason' => ConflictReason::class,
            'status' => ConflictStatus::class,
            'payload' => 'array',
            'device_sequence' => 'integer',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
