<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Privacy\TenantFinalization;
use Illuminate\Console\Command;

final class FinalizeDeletedTenants extends Command
{
    public const string NAME = 'ft:tenants:finalize';

    protected $signature = 'ft:tenants:finalize
        {--dry-run : List the workspaces that would be removed, without changing anything}';

    protected $description = 'Permanently remove the erased workspaces whose accounting retention period has passed';

    public function handle(TenantFinalization $finalization): int
    {
        $dryRun = $this->option('dry-run') === true;
        $finalized = $finalization->finalizeDue(dryRun: $dryRun);

        $this->info(sprintf($dryRun ? '%d workspace(s) would be removed.' : 'Removed %d workspace(s).', count($finalized)));

        return self::SUCCESS;
    }
}
