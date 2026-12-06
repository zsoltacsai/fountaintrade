<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportRunChange;
use FountainTrade\Import\Notifications\ImportFinishedNotification;
use FountainTrade\Import\Profiles\ImportProfile;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Profiles\ProfileRuntime;
use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Reading\TabularFile;
use FountainTrade\Import\Support\ImportPhase;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Support\Facades\DB;
use LogicException;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RunProcessor
{
    private const int MAX_CONSECUTIVE_INTERNAL_ERRORS = 20;

    public function __construct(
        private TargetRegistry $registry,
        private SourceFiles $files,
        private RecordBuilder $records,
        private KeyHasher $hasher,
        private ImportAudit $audit,
        private ProfileRepository $profiles,
        private NotificationCenter $notifications,
        private FeatureFlags $features,
        private LoggerInterface $logger,
    ) {}

    public function process(ImportRun $run, ImportPhase $phase): void
    {
        $target = $this->registry->find($run->target);

        if ($target === null) {
            $this->fail($run, $phase, 'target_unavailable');

            return;
        }

        try {
            $file = $this->files->open($run);
        } catch (ImportRunException $exception) {
            $this->fail($run, $phase, $exception->codeName);

            return;
        }

        if ($file === null) {
            $this->fail($run, $phase, 'storage_unavailable');

            return;
        }

        try {
            $this->prepare($run, $phase);
            $this->run($run, $phase, $target, $file);
        } catch (ImportRunException $exception) {
            $this->fail($run, $phase, $exception->codeName);
        } finally {
            $file->close();
        }
    }

    public function fail(ImportRun $run, ImportPhase $phase, string $code): void
    {
        $fileLevel = $phase !== ImportPhase::Apply;

        $run->forceFill([
            'status' => $fileLevel ? ImportStatus::ValidationFailed : ImportStatus::Failed,
            'failure_code' => $code,
            'heartbeat_at' => now(),
            ...($fileLevel ? [] : ['finished_at' => now()]),
        ])->save();

        if (! $fileLevel) {
            $this->sealChanges($run);
            $this->audit->record('import.run.failed', $run, $run->created_by, ['failure_code' => $code]);
            $this->notify($run, ImportStatus::Failed->value);
        }
    }

    public function cancel(ImportRun $run): void
    {
        $this->sealChanges($run);

        $run->forceFill([
            'status' => ImportStatus::Cancelled,
            'finished_at' => now(),
            'file_expires_at' => now()->addDays((int) config('import.file_retention_days', 7)),
        ])->save();

        $this->audit->record('import.run.cancelled', $run, $run->created_by, ImportAudit::counters($run));
        $this->notify($run, ImportStatus::Cancelled->value);
    }

    private function prepare(ImportRun $run, ImportPhase $phase): void
    {
        $existing = DB::table('import_run_rows')->where('run_id', $run->id)->where('phase', $phase->value)->exists();

        if ($phase === ImportPhase::Apply && $existing) {
            return;
        }

        DB::table('import_run_rows')->where('run_id', $run->id)->where('phase', $phase->value)->delete();

        if ($phase === ImportPhase::Validate) {
            DB::table('import_run_rows')->where('run_id', $run->id)->where('phase', ImportPhase::DryRun->value)->delete();
        }

        $run->forceFill([
            'rows_created' => 0, 'rows_updated' => 0, 'rows_unchanged' => 0, 'rows_skipped' => 0, 'rows_profile_skipped' => 0, 'rows_failed' => 0, 'rows_warning' => 0,
            'current_row' => 0, 'failure_code' => null,
        ])->save();
    }

    private function run(ImportRun $run, ImportPhase $phase, ImportTarget $target, TabularFile $file): void
    {
        $fields = $target->fields();
        $mapping = $run->mapping ?? [];
        $options = $run->options ?? [];
        $context = new ImportContext($run->id, $run->created_by, match ($phase) {
            ImportPhase::Validate => ImportMode::Plan,
            ImportPhase::DryRun => ImportMode::DryRun,
            ImportPhase::Apply => ImportMode::Apply,
            ImportPhase::Revert => throw new LogicException('revert_phase_unsupported'),
        }, $options);
        $clearEmpty = ($options['empty_value'] ?? 'ignore') === 'clear';
        $chunkSize = max(1, (int) config('import.chunk_size', 200));
        $maxRows = (int) config('import.max_rows');

        $profile = $this->profile($run, $target);
        $recordChanges = $phase === ImportPhase::Apply && $this->features->active('import.undo');
        $runtime = null;
        $headers = [];
        $buffer = [];
        $total = 0;
        $internalErrors = 0;

        foreach ($file->read($run->encoding ?? 'UTF-8', $run->delimiter ?? ';') as $rowNumber => $row) {
            if ($rowNumber < $run->header_row) {
                continue;
            }

            if ($rowNumber === $run->header_row) {
                $headers = $row->cells;

                if (count($headers) > (int) config('import.max_columns')) {
                    throw new ImportRunException('too_many_columns');
                }

                if ($profile !== null) {
                    if ($profile->missingRequired($profile->resolveColumns($headers)) !== []) {
                        throw new ImportRunException('profile_mismatch');
                    }

                    $runtime = ProfileRuntime::make($profile, $run->target, $headers, $options);
                }

                continue;
            }

            if (++$total > $maxRows) {
                throw new ImportRunException('too_many_rows');
            }

            $buffer[$rowNumber] = $row;

            if (count($buffer) >= $chunkSize) {
                if (! $this->chunk($run, $phase, $target, $context, $fields, $mapping, $clearEmpty, $buffer, $internalErrors, $runtime, $recordChanges)) {
                    $this->cancel($run);

                    return;
                }

                $buffer = [];
            }
        }

        if ($buffer !== [] && ! $this->chunk($run, $phase, $target, $context, $fields, $mapping, $clearEmpty, $buffer, $internalErrors, $runtime, $recordChanges)) {
            $this->cancel($run);

            return;
        }

        $this->complete($run, $phase, $headers, $mapping, $total, $runtime?->skippedCounts() ?? []);
    }

    private function profile(ImportRun $run, ImportTarget $target): ?ImportProfile
    {
        if ($run->profile === null) {
            return null;
        }

        $profile = $this->profiles->find($run->profile);

        if ($profile === null || $profile->version !== $run->profile_version || ! $profile->supports($run->target, $run->format) || ! $profile->declaredBy($target)) {
            throw new ImportRunException('profile_outdated');
        }

        return $profile;
    }

    /**
     * @param  list<ImportField>  $fields
     * @param  array<string, int>  $mapping
     * @param  array<int, SourceRow>  $buffer
     */
    private function chunk(ImportRun $run, ImportPhase $phase, ImportTarget $target, ImportContext $context, array $fields, array $mapping, bool $clearEmpty, array $buffer, int &$internalErrors, ?ProfileRuntime $runtime, bool $recordChanges): bool
    {
        $rowNumbers = array_keys($buffer);
        $done = $phase === ImportPhase::Apply ? $this->ledgerRows($run, $phase, $rowNumbers) : [];
        $duplicates = $phase === ImportPhase::Validate ? [] : $this->duplicateRows($run, $rowNumbers);
        $insert = [];
        $seen = [];

        foreach ($buffer as $rowNumber => $row) {
            if (isset($done[$rowNumber])) {
                continue;
            }

            if ($runtime?->skips($row) === true) {
                continue;
            }

            $built = $this->records->build($rowNumber, $fields, $mapping, $row, $clearEmpty, $runtime);

            if ($built->blank) {
                continue;
            }

            if ($runtime !== null) {
                $built = $runtime->refine($built, $row);

                if ($built === null) {
                    continue;
                }
            }

            $result = $this->evaluate($run, $phase, $target, $context, $built, isset($duplicates[$rowNumber]), $internalErrors, $recordChanges);

            if ($internalErrors >= self::MAX_CONSECUTIVE_INTERNAL_ERRORS) {
                throw new ImportRunException('internal');
            }

            if ($phase === ImportPhase::Validate && $result->key !== null && $result->outcome !== ImportOutcome::Failed) {
                $hash = $this->hasher->hash($run->tenant_id, $run->target, $result->key);

                if (isset($seen[$hash]) || $this->keySeen($run, $hash)) {
                    $result = $result->asDuplicate();
                } else {
                    $seen[$hash] = true;
                }
            }

            if (! $result->persisted) {
                $insert[] = $this->ledger($run, $phase, $rowNumber, $result);
            }
        }

        if ($insert !== []) {
            DB::table('import_run_rows')->insert($insert);
        }

        $this->recount($run, $phase);
        $run->forceFill(['current_row' => (int) array_key_last($buffer), 'heartbeat_at' => now()])->save();

        $cancelled = $phase === ImportPhase::Apply && ImportRun::query()->whereKey($run->id)->whereNotNull('cancel_requested_at')->exists();

        return ! $cancelled;
    }

    private function evaluate(ImportRun $run, ImportPhase $phase, ImportTarget $target, ImportContext $context, BuiltRow $built, bool $duplicate, int &$internalErrors, bool $recordChanges): RowResult
    {
        if ($built->hasErrors()) {
            return RowResult::failed($built->issues);
        }

        if ($duplicate) {
            return RowResult::failed($built->issues)->asDuplicate();
        }

        $record = $built->record;

        try {
            if ($phase === ImportPhase::Validate) {
                $result = $this->fromPlan($target->plan($record, $context), $built->issues);
            } elseif ($phase === ImportPhase::DryRun) {
                DB::beginTransaction();

                try {
                    $applied = $target->apply($record, $context);
                } finally {
                    DB::rollBack();
                }

                $result = new RowResult($applied->outcome, $applied->entityId, $applied->key, [...$built->issues, ...$applied->issues]);
            } else {
                $result = DB::transaction(function () use ($run, $phase, $target, $record, $context, $built, $recordChanges): RowResult {
                    $applied = $target->apply($record, $context);
                    $row = new RowResult($applied->outcome, $applied->entityId, $applied->key, [...$built->issues, ...$applied->issues], true);
                    DB::table('import_run_rows')->insert($this->ledger($run, $phase, $record->rowNumber, $row));

                    if ($recordChanges && $applied->change !== null) {
                        ImportRunChange::query()->create([
                            'run_id' => $run->id,
                            'row_number' => $record->rowNumber,
                            'entity_id' => (int) $applied->change->entityId,
                            'action' => $applied->change->action->value,
                            'before' => $applied->change->before,
                            'after_hash' => $applied->change->afterHash,
                            'expires_at' => now()->addDays((int) config('import.undo_window_days', 14)),
                            'created_at' => now(),
                        ]);
                    }

                    return $row;
                });
            }

            $internalErrors = 0;

            return $result;
        } catch (Throwable $exception) {
            $internalErrors++;
            $this->logger->error('import.row_failed', ['run_id' => $run->id, 'row' => $record->rowNumber, 'error' => $exception::class]);

            return RowResult::failed([new ImportIssue('internal_error')]);
        }
    }

    /**
     * @param  list<ImportIssue>  $extra
     */
    private function fromPlan(ImportPlan $plan, array $extra): RowResult
    {
        $outcome = match ($plan->action) {
            ImportAction::Create => ImportOutcome::Created,
            ImportAction::Update => ImportOutcome::Updated,
            ImportAction::Unchanged => ImportOutcome::Unchanged,
            ImportAction::Skip => ImportOutcome::Skipped,
            ImportAction::Invalid => ImportOutcome::Failed,
        };

        return new RowResult($outcome, $plan->entityId, $outcome === ImportOutcome::Failed ? null : $plan->key, [...$extra, ...$plan->issues]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ledger(ImportRun $run, ImportPhase $phase, int $rowNumber, RowResult $result): array
    {
        return [
            'tenant_id' => $run->tenant_id,
            'run_id' => $run->id,
            'phase' => $phase->value,
            'row_number' => $rowNumber,
            'outcome' => $result->outcome->value,
            'entity_id' => is_numeric($result->entityId) ? (int) $result->entityId : null,
            'key_hmac' => $result->key === null ? null : $this->hasher->hash($run->tenant_id, $run->target, $result->key),
            'has_warning' => array_any($result->issues, static fn (ImportIssue $issue): bool => ! $issue->isError()),
            'issues' => $result->issues === [] ? null : json_encode(array_map(static fn (ImportIssue $issue): array => $issue->toArray(), $result->issues), JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ];
    }

    private function keySeen(ImportRun $run, string $hash): bool
    {
        return DB::table('import_run_rows')
            ->where('run_id', $run->id)
            ->where('phase', ImportPhase::Validate->value)
            ->where('key_hmac', $hash)
            ->where('outcome', '!=', ImportOutcome::Failed->value)
            ->exists();
    }

    /**
     * @param  list<int>  $rowNumbers
     * @return array<int, true>
     */
    private function ledgerRows(ImportRun $run, ImportPhase $phase, array $rowNumbers): array
    {
        if ($rowNumbers === []) {
            return [];
        }

        $done = [];

        foreach (DB::table('import_run_rows')
            ->where('run_id', $run->id)->where('phase', $phase->value)
            ->whereBetween('row_number', [min($rowNumbers), max($rowNumbers)])
            ->pluck('row_number') as $number) {
            $done[(int) $number] = true;
        }

        return $done;
    }

    /**
     * @param  list<int>  $rowNumbers
     * @return array<int, true>
     */
    private function duplicateRows(ImportRun $run, array $rowNumbers): array
    {
        if ($rowNumbers === []) {
            return [];
        }

        $duplicates = [];

        $rows = DB::table('import_run_rows')
            ->where('run_id', $run->id)->where('phase', ImportPhase::Validate->value)
            ->where('outcome', ImportOutcome::Failed->value)
            ->whereBetween('row_number', [min($rowNumbers), max($rowNumbers)])
            ->get(['row_number', 'issues']);

        foreach ($rows as $row) {
            $issues = is_string($row->issues) ? json_decode($row->issues, true) : [];

            if (is_array($issues) && array_any($issues, static fn (mixed $issue): bool => is_array($issue) && ($issue['code'] ?? null) === 'duplicate_key_in_file')) {
                $duplicates[(int) $row->row_number] = true;
            }
        }

        return $duplicates;
    }

    private function recount(ImportRun $run, ImportPhase $phase): void
    {
        $counts = DB::table('import_run_rows')
            ->where('run_id', $run->id)->where('phase', $phase->value)
            ->selectRaw('outcome, count(*) as total, sum(case when has_warning then 1 else 0 end) as warnings')
            ->groupBy('outcome')
            ->get();

        $totals = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        $warnings = 0;

        foreach ($counts as $row) {
            $totals[(string) $row->outcome] = (int) $row->total;
            $warnings += (int) $row->warnings;
        }

        $run->forceFill([
            'rows_created' => $totals['created'],
            'rows_updated' => $totals['updated'],
            'rows_unchanged' => $totals['unchanged'],
            'rows_skipped' => $totals['skipped'],
            'rows_failed' => $totals['failed'],
            'rows_warning' => $warnings,
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, int>  $mapping
     * @param  array<string, int>  $skipped
     */
    private function complete(ImportRun $run, ImportPhase $phase, array $headers, array $mapping, int $total, array $skipped): void
    {
        $this->recount($run, $phase);
        $run->forceFill(['rows_profile_skipped' => array_sum($skipped)]);

        if ($phase === ImportPhase::Validate) {
            $mapped = array_flip($mapping);
            $issues = [];

            foreach ($headers as $index => $header) {
                if (! isset($mapped[$index]) && count($issues) < 50) {
                    $issues[] = ['code' => 'column_skipped', 'column' => mb_substr($header, 0, 80)];
                }
            }

            foreach ($skipped as $reason => $count) {
                $issues[] = ['code' => 'profile_skipped_'.$reason, 'count' => $count];
            }

            $run->forceFill(['rows_total' => $total, 'file_issues' => $issues]);

            if ($total === 0) {
                $this->fail($run, $phase, 'no_rows');

                return;
            }

            $run->forceFill(['status' => ImportStatus::Validated, 'validated_hash' => $run->mapping_hash, 'heartbeat_at' => now()])->save();

            return;
        }

        if ($phase === ImportPhase::DryRun) {
            $run->forceFill(['status' => ImportStatus::DryRunDone, 'heartbeat_at' => now()])->save();

            return;
        }

        $this->sealChanges($run);

        $status = $run->rows_failed > 0 ? ImportStatus::CompletedWithErrors : ImportStatus::Completed;

        $run->forceFill([
            'status' => $status,
            'finished_at' => now(),
            'current_row' => $run->rows_total,
            'file_expires_at' => now()->addDays((int) config('import.file_retention_days', 7)),
        ])->save();

        $this->audit->record('import.run.completed', $run, $run->created_by, ImportAudit::counters($run));
        $this->notify($run, $status->value);
    }

    private function sealChanges(ImportRun $run): void
    {
        DB::table('import_run_changes')
            ->where('run_id', $run->id)
            ->whereNull('revert_outcome')
            ->update(['expires_at' => now()->addDays((int) config('import.undo_window_days', 14))]);
    }

    private function notify(ImportRun $run, string $status): void
    {
        $user = $run->created_by === null ? null : User::query()->find($run->created_by);

        if (! $user instanceof User) {
            return;
        }

        try {
            $this->notifications->send($user, new ImportFinishedNotification($run->id, $status, $run->locale), $run->tenant_id);
        } catch (Throwable $exception) {
            $this->logger->error('import.notification_failed', ['run_id' => $run->id, 'error' => $exception::class]);
        }
    }
}
