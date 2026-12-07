<?php

declare(strict_types=1);

namespace FountainTrade\Import\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Import\Support\ImportPhase;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $target
 * @property ImportStatus $status
 * @property ImportPhase|null $phase
 * @property int|null $created_by
 * @property string $locale
 * @property string $original_name
 * @property string|null $source_path
 * @property int $source_size
 * @property string $source_sha256
 * @property string $format
 * @property string|null $encoding
 * @property string|null $delimiter
 * @property string|null $sheet
 * @property list<array{name: string, rows: int, columns: int}>|null $sheets
 * @property string|null $profile
 * @property int|null $profile_version
 * @property int $header_row
 * @property array<string, int>|null $mapping
 * @property string|null $mapping_hash
 * @property string|null $validated_hash
 * @property array<string, string>|null $options
 * @property list<array{code: string, column?: string, count?: int}>|null $file_issues
 * @property int $rows_total
 * @property int $current_row
 * @property int $rows_created
 * @property int $rows_updated
 * @property int $rows_unchanged
 * @property int $rows_skipped
 * @property int $rows_profile_skipped
 * @property int $rows_failed
 * @property int $rows_warning
 * @property int $rows_reverted
 * @property int $rows_revert_skipped
 * @property int|null $reverted_by
 * @property string|null $failure_code
 * @property Carbon|null $cancel_requested_at
 * @property Carbon|null $heartbeat_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $revert_started_at
 * @property Carbon|null $reverted_at
 * @property Carbon|null $file_expires_at
 * @property Carbon|null $file_deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'target', 'status', 'phase', 'created_by', 'locale', 'original_name', 'source_path', 'source_size', 'source_sha256',
    'format', 'encoding', 'delimiter', 'sheet', 'sheets', 'profile', 'profile_version', 'header_row', 'mapping', 'mapping_hash', 'validated_hash', 'options', 'file_issues',
    'rows_total', 'current_row', 'rows_created', 'rows_updated', 'rows_unchanged', 'rows_skipped', 'rows_profile_skipped', 'rows_failed',
    'rows_warning', 'rows_reverted', 'rows_revert_skipped', 'reverted_by', 'failure_code', 'cancel_requested_at', 'heartbeat_at', 'started_at', 'finished_at', 'revert_started_at', 'reverted_at',
    'file_expires_at', 'file_deleted_at',
])]
final class ImportRun extends Model
{
    use BelongsToTenant;

    protected $table = 'import_runs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'phase' => ImportPhase::class,
            'mapping' => 'array',
            'options' => 'array',
            'file_issues' => 'array',
            'sheets' => 'array',
            'cancel_requested_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'revert_started_at' => 'datetime',
            'reverted_at' => 'datetime',
            'file_expires_at' => 'datetime',
            'file_deleted_at' => 'datetime',
        ];
    }

    public function ledgerPhase(): ImportPhase
    {
        return match ($this->phase) {
            null => ImportPhase::Validate,
            ImportPhase::Revert => ImportPhase::Apply,
            default => $this->phase,
        };
    }

    public function hasFile(): bool
    {
        return $this->source_path !== null && $this->file_deleted_at === null;
    }

    public function isStalled(): bool
    {
        if (! in_array($this->status, [ImportStatus::Running, ImportStatus::Reverting], true) || $this->heartbeat_at === null) {
            return false;
        }

        return $this->heartbeat_at->lt(now()->subMinutes((int) config('import.stalled_after_minutes', 15)));
    }
}
