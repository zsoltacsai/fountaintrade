<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Storage\MigrationOutcome;
use App\Storage\StorageMigrator;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class MigrateStorage extends Command
{
    protected $signature = 'ft:storage:migrate
        {from : The disk to copy from (a name in config/filesystems.php)}
        {to : The disk to copy to}
        {--execute : Copy the files (without it the command only reports what it would do)}
        {--prefix= : Only the files under this path prefix}
        {--without-object-lock : Copy even though the platform invoice object lock is enabled (the lock is not carried over)}';

    protected $description = 'Copy the application files between two storage disks with a sha256 check (never deletes from the source, safe to repeat)';

    public function handle(StorageMigrator $migrator): int
    {
        $execute = (bool) $this->option('execute');

        if ($execute && config('invoicing.retention.object_lock.enabled') === true && ! $this->option('without-object-lock')) {
            $this->error('The platform invoice object lock is enabled and a copy does not carry the retention over: use the provider replication, or pass --without-object-lock after the owner has accepted it.');

            return self::FAILURE;
        }

        $this->line($execute ? 'Copying (--execute).' : 'Dry run: nothing is written. Pass --execute to copy.');

        try {
            $report = $migrator->migrate(
                (string) $this->argument('from'),
                (string) $this->argument('to'),
                (string) $this->option('prefix'),
                $execute,
                function (string $path, MigrationOutcome $outcome, string $detail): void {
                    if ($outcome === MigrationOutcome::Conflict || $outcome === MigrationOutcome::Failed || $this->output->isVerbose()) {
                        $this->line(sprintf('%-10s %s%s', $outcome->value, $path, $outcome === MigrationOutcome::Copied || $detail === '' ? '' : ' ('.$detail.')'));
                    }
                },
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf(
            'files: %d, %s: %d, identical: %d, conflict: %d, failed: %d, bytes: %d',
            $report->total(),
            $execute ? 'copied' : 'would copy',
            $report->count($execute ? MigrationOutcome::Copied : MigrationOutcome::WouldCopy),
            $report->count(MigrationOutcome::Identical),
            $report->count(MigrationOutcome::Conflict),
            $report->count(MigrationOutcome::Failed),
            $report->bytes(),
        ));

        return $report->clean() ? self::SUCCESS : self::FAILURE;
    }
}
