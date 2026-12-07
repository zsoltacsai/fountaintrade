<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property Carbon $applicable_date
 * @property string $level
 * @property Carbon $notified_at
 */
#[Fillable(['applicable_date', 'level', 'notified_at'])]
final class ReceiptDeadlineAlert extends Model
{
    use BelongsToTenant;

    protected $table = 'receipt_data_deadline_alerts';

    protected function casts(): array
    {
        return [
            'applicable_date' => 'date',
            'notified_at' => 'datetime',
        ];
    }
}
