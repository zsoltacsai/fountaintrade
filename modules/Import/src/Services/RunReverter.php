<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportRunChange;
use FountainTrade\Import\Notifications\ImportFinishedNotification;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RunReverter
{
    private const int MAX_CONSECUTIVE_INTERNAL_ERRORS = 20;

    public function __construct(
        private TargetRegistry $registry,
        private ImportAudit $audit,
        private NotificationCenter $notifications,
        private LoggerInterface $logger,
    ) {}

    public function process(ImportRun $run): void
    {
        $target = $this->registry->find($run->target);

        if ($target === null) {
            $this->fail($run, 'target_unavailable');

            return;
        }

        try {
            $this->revertAll($run, $target);
        } catch (ImportRunException $exception) {
            $this->fail($run, $exception->codeName);

            return;
        }

        $this->complete($run);
    }

    public function fail(ImportRun $run, string $code): void
    {
        $this->seal($run, $code);

        $this->audit->record('import.run.revert_failed', $run, $run->reverted_by, ['failure_code' => $code, ...$this->counters($run)]);
        $this->notify($run);
    }

    private function revertAll(ImportRun $run, ImportTarget $target): void
    {
        $context = new ImportContext($run->id, $run->reverted_by, ImportMode::Revert, $run->options ?? []);
        $chunkSize = max(1, (int) config('import.chunk_size', 200));
        $internalErrors = 0;

        do {
            $changes = ImportRunChange::query()
                ->where('run_id', $run->id)
                ->whereNull('revert_outcome')
                ->orderByDesc('row_number')
                ->limit($chunkSize)
                ->get();

            foreach ($changes as $change) {
                $this->revertOne($target, $change, $context, $internalErrors);

                if ($internalErrors >= self::MAX_CONSECUTIVE_INTERNAL_ERRORS) {
                    throw new ImportRunException('internal');
                }
            }

            $run->forceFill(['heartbeat_at' => now()])->save();
        } while ($changes->isNotEmpty());
    }

    private function revertOne(ImportTarget $target, ImportRunChange $change, ImportContext $context, int &$internalErrors): void
    {
        try {
            DB::transaction(function () use ($target, $change, $context): void {
                $result = $target->revert(new ImportChange(ImportOutcome::from($change->action), $change->entity_id, $change->before, $change->after_hash), $context);

                $this->mark($change, $result->outcome->value, $result->reason);
            });

            $internalErrors = 0;
        } catch (Throwable $exception) {
            $internalErrors++;
            $this->logger->error('import.revert_row_failed', ['run_id' => $change->run_id, 'row' => $change->row_number, 'error' => $exception::class]);
            $this->mark($change, 'skipped', 'internal_error');
        }
    }

    private function mark(ImportRunChange $change, string $outcome, ?string $reason): void
    {
        ImportRunChange::query()->whereKey($change->id)->update([
            'revert_outcome' => $outcome,
            'revert_reason' => $reason,
            'reverted_at' => now(),
        ]);
    }

    private function complete(ImportRun $run): void
    {
        $this->seal($run, null);

        $this->audit->record('import.run.reverted', $run, $run->reverted_by, $this->counters($run));
        $this->notify($run);
    }

    private function seal(ImportRun $run, ?string $failureCode): void
    {
        $reverted = ImportRunChange::query()->where('run_id', $run->id)->where('revert_outcome', 'reverted')->count();
        $skipped = ImportRunChange::query()->where('run_id', $run->id)->where('revert_outcome', 'skipped')->count();
        $pending = ImportRunChange::query()->where('run_id', $run->id)->whereNull('revert_outcome')->exists();

        $run->forceFill([
            'status' => $failureCode === null && $skipped === 0 && ! $pending ? ImportStatus::Reverted : ImportStatus::PartiallyReverted,
            'failure_code' => $failureCode,
            'rows_reverted' => $reverted,
            'rows_revert_skipped' => $skipped,
            'reverted_at' => now(),
            'heartbeat_at' => now(),
        ])->save();
    }

    /**
     * @return array<string, int>
     */
    private function counters(ImportRun $run): array
    {
        return ['reverted' => $run->rows_reverted, 'revert_skipped' => $run->rows_revert_skipped];
    }

    private function notify(ImportRun $run): void
    {
        $user = $run->reverted_by === null ? null : User::query()->find($run->reverted_by);

        if (! $user instanceof User) {
            return;
        }

        try {
            $this->notifications->send($user, new ImportFinishedNotification($run->id, $run->status->value, $run->locale), $run->tenant_id);
        } catch (Throwable $exception) {
            $this->logger->error('import.notification_failed', ['run_id' => $run->id, 'error' => $exception::class]);
        }
    }
}
