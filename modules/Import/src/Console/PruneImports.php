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

    protected $description = 'Delete the expired import source files and the old import row ledger';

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

        $this->info(sprintf('Deleted %d import source files and %d ledger rows.', $files, $rows));

        return self::SUCCESS;
    }
}
