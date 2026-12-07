<?php

declare(strict_types=1);

namespace FountainTrade\Import\Console;

use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Services\ImportAudit;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\DB;

final class PruneImports extends Command
{
    public const string NAME = 'ft:import:prune';

    protected $signature = self::NAME;

    protected $description = 'Delete the expired import source files, the old import row ledger and the expired undo snapshots';

    public function handle(FilesystemManager $storage, ImportAudit $audit): int
    {
        $disk = $storage->disk((string) config('import.disk', 's3'));
        $files = 0;

        ImportRun::withoutTenantScope()
            ->whereNull('file_deleted_at')
            ->whereNotNull('source_path')
            ->where('file_expires_at', '<', now())
            ->orderBy('id')
            ->each(function (ImportRun $run) use ($disk, $audit, &$files): void {
                if ($run->status->isActive()) {
                    return;
                }

                $disk->delete((string) $run->source_path);

                $run->forceFill([
                    'source_path' => null,
                    'file_deleted_at' => now(),
                    'status' => $run->status->isFinished() ? $run->status : ImportStatus::Expired,
                ])->save();

                $audit->record('import.file.deleted', $run, null, ['reason' => 'expired']);
                $files++;
            });

        $cutoff = now()->subDays((int) config('import.ledger_retention_days', 90));
        $rows = 0;

        do {
            $ids = DB::table('import_run_rows')->where('created_at', '<', $cutoff)->orderBy('id')->limit(1000)->pluck('id')->all();
            $deleted = $ids === [] ? 0 : DB::table('import_run_rows')->whereIn('id', $ids)->delete();
            $rows += $deleted;
        } while ($deleted > 0);

        $changes = 0;
        $activeRuns = ImportRun::withoutTenantScope()
            ->whereIn('status', array_map(static fn (ImportStatus $status): string => $status->value, array_filter(ImportStatus::cases(), static fn (ImportStatus $status): bool => $status->isActive())))
            ->select('id');

        do {
            $ids = DB::table('import_run_changes')->where('expires_at', '<', now())->whereNotIn('run_id', $activeRuns->toBase())->orderBy('id')->limit(1000)->pluck('id')->all();
            $deleted = $ids === [] ? 0 : DB::table('import_run_changes')->whereIn('id', $ids)->delete();
            $changes += $deleted;
        } while ($deleted > 0);

        $this->info(sprintf('Deleted %d import source files, %d ledger rows and %d undo snapshots.', $files, $rows, $changes));

        return self::SUCCESS;
    }
}
