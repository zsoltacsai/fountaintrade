<?php

declare(strict_types=1);

namespace FountainTrade\Import\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $run_id
 * @property string $phase
 * @property int $row_number
 * @property string $outcome
 * @property int|null $entity_id
 * @property string|null $key_hmac
 * @property bool $has_warning
 * @property list<array{code: string, field: string|null, severity: string}>|null $issues
 * @property Carbon|null $created_at
 */
#[Fillable(['run_id', 'phase', 'row_number', 'outcome', 'entity_id', 'key_hmac', 'has_warning', 'issues', 'created_at'])]
final class ImportRunRow extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'import_run_rows';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issues' => 'array',
            'has_warning' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
