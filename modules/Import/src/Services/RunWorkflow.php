<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Jobs\ProcessImportRun;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportRunChange;
use FountainTrade\Import\Profiles\ImportProfile;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Reading\EncodingDetector;
use FountainTrade\Import\Reading\SpreadsheetFile;
use FountainTrade\Import\Support\ImportPhase;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class RunWorkflow
{
    private const array ENGINE_OPTIONS = [
        'on_existing' => ['update', 'skip'],
        'empty_value' => ['ignore', 'clear'],
        'error_policy' => ['skip_invalid', 'require_clean'],
    ];

    public function __construct(
        private ColumnMapper $mapper,
        private ImportAudit $audit,
        private FilesystemManager $storage,
        private ProfileRepository $profiles,
    ) {}

    /**
     * @param  array<string, mixed>  $mapping
     * @param  array<string, mixed>  $options
     * @param  list<string>  $headers
     */
    public function saveMapping(ImportRun $run, ImportTarget $target, array $mapping, array $options, ?string $encoding, ?string $delimiter, int $headerRow, int $columnCount, ?string $sheet = null, ?string $profileKey = null, array $headers = []): ImportRun
    {
        if (! $run->status->isEditable() || ! $run->hasFile()) {
            throw new ImportRunException('run_not_editable', 409);
        }

        if ($run->format === 'csv') {
            if (! in_array($encoding, EncodingDetector::SUPPORTED, true) || ! in_array($delimiter, [';', ',', "\t"], true)) {
                throw new ImportRunException('invalid_option');
            }

            $sheet = null;
        } else {
            $encoding = null;
            $delimiter = null;
            $sheet ??= $run->sheet;
            $known = array_find($run->sheets ?? [], static fn (array $candidate): bool => $candidate['name'] === $sheet);

            if ($known === null) {
                throw new ImportRunException('sheet_unavailable');
            }

            SpreadsheetFile::assertSheetWithinLimits($known);
        }

        $clean = $this->mapper->validate($target->fields(), $mapping, $columnCount);
        $profile = $this->profile($run, $target, $profileKey, $headers);
        $resolved = $this->options($target, $options, $profile);

        $run->forceFill([
            'mapping' => $clean,
            'options' => $resolved,
            'encoding' => $encoding,
            'delimiter' => $delimiter,
            'sheet' => $sheet,
            'profile' => $profile?->key,
            'profile_version' => $profile?->version,
            'header_row' => $headerRow,
            'mapping_hash' => $this->mapper->hash($clean, $resolved, $encoding, $delimiter, $headerRow, $sheet, $profile?->key, $profile?->version),
            'validated_hash' => null,
            'status' => ImportStatus::Mapped,
            'failure_code' => null,
            'file_issues' => null,
        ])->save();

        return $run;
    }

    public function queueValidation(ImportRun $run): void
    {
        if (! $run->status->isEditable() || $run->mapping === null || ! $run->hasFile()) {
            throw new ImportRunException('run_not_ready', 409);
        }

        $this->transition($run, [$run->status], ImportStatus::Validating, ImportPhase::Validate);
        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::Validate->value);
    }

    public function queueDryRun(ImportRun $run): void
    {
        $this->assertValidated($run);
        $this->transition($run, [ImportStatus::Validated, ImportStatus::DryRunDone], ImportStatus::DryRunning, ImportPhase::DryRun);
        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::DryRun->value);
    }

    public function start(ImportRun $run, User $user): void
    {
        $this->assertValidated($run);

        if (($run->options['error_policy'] ?? 'skip_invalid') === 'require_clean' && $run->rows_failed > 0) {
            throw new ImportRunException('errors_present');
        }

        if (($run->options['error_policy'] ?? 'skip_invalid') === 'require_clean' && $this->hasBlockingWarnings($run)) {
            throw new ImportRunException('blocking_warnings_present');
        }

        $this->withExclusiveTarget($run, function () use ($run): void {
            $this->transition($run, [ImportStatus::Validated, ImportStatus::DryRunDone], ImportStatus::Queued, ImportPhase::Apply);
        });

        $this->audit->record('import.run.started', $run, $user->id, ['rows_total' => $run->rows_total, ...($run->profile === null ? [] : ['profile' => $run->profile, 'profile_version' => (int) $run->profile_version])]);
        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::Apply->value);
    }

    private function hasBlockingWarnings(ImportRun $run): bool
    {
        $codes = config('import.require_clean_blocking_warnings', []);

        if (! is_array($codes) || $codes === []) {
            return false;
        }

        $query = DB::table('import_run_rows')
            ->where('run_id', $run->id)
            ->where('phase', ImportPhase::Validate->value)
            ->where('has_warning', true)
            ->where(static function (Builder $where) use ($codes): void {
                foreach ($codes as $code) {
                    if (is_string($code)) {
                        $where->orWhere('issues', 'like', '%"code":"'.$code.'"%');
                    }
                }
            });

        return $query->exists();
    }

    public function cancel(ImportRun $run): void
    {
        if (! in_array($run->status, [ImportStatus::Queued, ImportStatus::Running], true)) {
            throw new ImportRunException('not_cancellable', 409);
        }

        $run->forceFill(['cancel_requested_at' => now()])->save();
    }

    public function pendingReverts(ImportRun $run): int
    {
        if (! $run->status->canRevert()) {
            return 0;
        }

        return ImportRunChange::query()->where('run_id', $run->id)->whereNull('revert_outcome')->where('expires_at', '>', now())->count();
    }

    public function revert(ImportRun $run, User $user): void
    {
        if (! $run->status->canRevert()) {
            throw new ImportRunException('not_revertible', 409);
        }

        $pending = $this->pendingReverts($run);

        if ($pending === 0) {
            throw new ImportRunException('revert_unavailable', 409);
        }

        $this->withExclusiveTarget($run, function () use ($run, $user): void {
            $this->transition($run, [$run->status], ImportStatus::Reverting, ImportPhase::Revert);
            $run->forceFill(['reverted_by' => $user->id, 'revert_started_at' => now(), 'reverted_at' => null])->save();
        });

        $this->audit->record('import.run.revert_started', $run, $user->id, ['pending' => $pending]);
        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::Revert->value);
    }

    public function resume(ImportRun $run): void
    {
        if ($run->status === ImportStatus::Reverting && $run->isStalled()) {
            $this->resumeRevert($run);

            return;
        }

        $resumable = ($run->status === ImportStatus::Failed || $run->isStalled()) && $run->phase === ImportPhase::Apply && $run->hasFile();

        if (! $resumable) {
            throw new ImportRunException('not_resumable', 409);
        }

        $this->withExclusiveTarget($run, static function () use ($run): void {
            $run->forceFill([
                'status' => ImportStatus::Queued,
                'failure_code' => null,
                'finished_at' => null,
                'cancel_requested_at' => null,
                'heartbeat_at' => now(),
            ])->save();
        });

        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::Apply->value);
    }

    private function resumeRevert(ImportRun $run): void
    {
        $this->withExclusiveTarget($run, static function () use ($run): void {
            $run->forceFill(['heartbeat_at' => now()])->save();
        });

        $this->audit->record('import.run.revert_resumed', $run, $run->reverted_by, []);
        ProcessImportRun::dispatch($run->tenant_id, $run->id, ImportPhase::Revert->value);
    }

    public function deleteFile(ImportRun $run, User $user): void
    {
        if ($run->status->isActive()) {
            throw new ImportRunException('run_in_progress', 409);
        }

        if ($run->source_path !== null) {
            $this->storage->disk((string) config('import.disk', 's3'))->delete($run->source_path);
        }

        $run->forceFill([
            'source_path' => null,
            'file_deleted_at' => now(),
            'status' => $run->status->isFinished() ? $run->status : ImportStatus::Expired,
        ])->save();

        $this->audit->record('import.file.deleted', $run, $user->id, ['reason' => 'manual']);
    }

    private function withExclusiveTarget(ImportRun $run, callable $callback): void
    {
        $lock = Cache::lock('tenant:'.$run->tenant_id.':import:'.$run->target, 30);

        if (! $lock->get()) {
            throw new ImportRunException('run_in_progress', 409);
        }

        try {
            $busy = ImportRun::query()
                ->where('target', $run->target)
                ->whereKeyNot($run->id)
                ->whereIn('status', array_map(static fn (ImportStatus $status): string => $status->value, array_filter(ImportStatus::cases(), static fn (ImportStatus $status): bool => $status->isActive())))
                ->exists();

            if ($busy) {
                throw new ImportRunException('run_in_progress', 409);
            }

            $callback();
        } finally {
            $lock->release();
        }
    }

    private function assertValidated(ImportRun $run): void
    {
        if (! $run->status->canStart() || $run->mapping_hash === null || $run->validated_hash !== $run->mapping_hash || ! $run->hasFile()) {
            throw new ImportRunException('revalidate_required', 409);
        }
    }

    /**
     * @param  list<ImportStatus>  $from
     */
    private function transition(ImportRun $run, array $from, ImportStatus $to, ImportPhase $phase): void
    {
        $changed = ImportRun::query()
            ->whereKey($run->id)
            ->whereIn('status', array_map(static fn (ImportStatus $status): string => $status->value, $from))
            ->update(['status' => $to->value, 'phase' => $phase->value, 'failure_code' => null, 'cancel_requested_at' => null, 'heartbeat_at' => now()]);

        if ($changed !== 1) {
            throw new ImportRunException('run_in_progress', 409);
        }

        $run->refresh();
    }

    /**
     * @param  list<string>  $headers
     */
    private function profile(ImportRun $run, ImportTarget $target, ?string $key, array $headers): ?ImportProfile
    {
        if ($key === null || $key === '') {
            return null;
        }

        $profile = $this->profiles->find($key);

        if ($profile === null || ! $profile->supports($run->target, $run->format) || ! $profile->declaredBy($target)) {
            throw new ImportRunException('profile_unavailable');
        }

        if ($profile->missingRequired($profile->resolveColumns($headers)) !== []) {
            throw new ImportRunException('profile_mismatch');
        }

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function options(ImportTarget $target, array $input, ?ImportProfile $profile = null): array
    {
        $allowed = self::ENGINE_OPTIONS;
        $declared = [...$target->options(), ...($profile->options ?? [])];

        foreach ($declared as $option) {
            $allowed[$option->key] = $option->values;
        }

        $resolved = [];

        foreach ($allowed as $key => $values) {
            $default = $key === 'on_existing' ? 'update' : ($key === 'empty_value' ? 'ignore' : ($key === 'error_policy' ? 'skip_invalid' : ''));

            foreach ($declared as $option) {
                if ($option->key === $key) {
                    $default = $option->default;
                }
            }

            $value = $input[$key] ?? $default;

            if (! is_string($value) || ! in_array($value, $values, true)) {
                throw new ImportRunException('invalid_option');
            }

            $resolved[$key] = $value;
        }

        return $resolved;
    }
}
