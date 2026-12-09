<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Console;

use FountainTrade\Pos\Offline\ConflictEmailScrubber;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Carbon;

final class ScrubConflictReceiptEmails extends Command
{
    public const string NAME = 'ft:pos:scrub-conflict-emails';

    protected $signature = 'ft:pos:scrub-conflict-emails
        {--days= : Retention window in days instead of pos.offline.conflict_email_days}
        {--dry-run : Report the number of conflicts that would be scrubbed}';

    protected $description = 'Remove the buyer e-mail address from offline conflicts older than the retention window';

    public function handle(ConfigRepository $config, ConflictEmailScrubber $scrubber): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) $config->get('pos.offline.conflict_email_days', 14);

        if ($days <= 0) {
            $this->info('Conflict e-mail retention is disabled.');

            return self::SUCCESS;
        }

        $cutoff = Carbon::now()->subDays($days);
        $dryRun = $this->option('dry-run') === true;
        $count = $scrubber->createdBefore($cutoff, $dryRun);

        $this->info(sprintf('%s %d offline conflicts older than %s.', $dryRun ? 'Would scrub' : 'Scrubbed', $count, $cutoff->format('Y-m-d H:i:s')));

        return self::SUCCESS;
    }
}
