<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int $line_no
 * @property string $name
 * @property int $planned_minutes
 * @property string $status
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int|null $actual_minutes
 * @property int|null $actor_id
 */
#[Fillable(['order_id', 'line_no', 'name', 'planned_minutes', 'status', 'started_at', 'finished_at', 'actual_minutes', 'actor_id'])]
final class OrderOperation extends Model
{
    use BelongsToTenant;

    public const string PENDING = 'pending';

    public const string IN_PROGRESS = 'in_progress';

    public const string DONE = 'done';

    protected $table = 'manufacturing_order_operations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'line_no' => 'integer',
            'planned_minutes' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'actual_minutes' => 'integer',
            'actor_id' => 'integer',
        ];
    }
}
