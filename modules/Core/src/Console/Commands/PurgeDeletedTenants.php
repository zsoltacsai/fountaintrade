<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;

final class PurgeDeletedTenants extends Command
{
    public const string NAME = 'ft:tenants:purge';

    protected $signature = 'ft:tenants:purge
        {--dry-run : List the number of workspaces whose deletion request is due, without changing anything}';

    protected $description = 'Erase the personal data of the workspaces whose deletion grace period has passed';

    public function handle(TenantLifecycle $lifecycle, DatabaseManager $database): int
    {
        if ($this->option('dry-run') === true) {
            $due = $database->table('core_tenant_lifecycle_requests')
                ->where('type', 'deletion')
                ->where('status', 'pending')
                ->where('scheduled_for', '<=', CarbonImmutable::now())
                ->count();

            $this->info(sprintf('%d workspace deletion(s) are due.', $due));

            return self::SUCCESS;
        }

        $purged = $lifecycle->purgeDue();
        $this->info(sprintf('Erased %d workspace(s).', count($purged)));

        return self::SUCCESS;
    }
}
