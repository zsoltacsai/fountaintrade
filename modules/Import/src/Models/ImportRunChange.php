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
 * @property int $row_number
 * @property int $entity_id
 * @property string $action
 * @property array<string, scalar|null> $before
 * @property string $after_hash
 * @property Carbon $expires_at
 * @property Carbon|null $reverted_at
 * @property string|null $revert_outcome
 * @property string|null $revert_reason
 * @property Carbon|null $created_at
 */
#[Fillable(['run_id', 'row_number', 'entity_id', 'action', 'before', 'after_hash', 'expires_at', 'reverted_at', 'revert_outcome', 'revert_reason', 'created_at'])]
final class ImportRunChange extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'import_run_changes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before' => 'encrypted:array',
            'expires_at' => 'datetime',
            'reverted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
