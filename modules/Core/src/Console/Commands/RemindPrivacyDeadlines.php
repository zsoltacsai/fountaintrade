<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Privacy\PrivacyDeadlineReminders;
use Illuminate\Console\Command;

final class RemindPrivacyDeadlines extends Command
{
    public const string NAME = 'ft:privacy:remind-deadlines';

    protected $signature = 'ft:privacy:remind-deadlines
        {--dry-run : Count the reminders that would be sent, without sending anything}';

    protected $description = 'Remind the workspace owners of data subject requests that are due soon or overdue';

    public function handle(PrivacyDeadlineReminders $reminders): int
    {
        $sent = $reminders->send(dryRun: $this->option('dry-run') === true);

        $this->info(sprintf('Due soon: %d, overdue: %d.', $sent['due_soon'], $sent['overdue']));

        return self::SUCCESS;
    }
}
