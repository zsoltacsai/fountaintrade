<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Authorization\PermissionSynchronizer;
use Illuminate\Console\Command;

final class SyncPermissions extends Command
{
    public const string NAME = 'ft:permissions:sync';

    protected $signature = 'ft:permissions:sync';

    protected $description = 'Create the declared module permissions and the system roles, and grant the declared defaults (idempotent, expand-only)';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();

        $this->components->twoColumnDetail('Created permissions', (string) count($result->createdPermissions));
        $this->components->twoColumnDetail('Created system roles', (string) count($result->createdRoles));
        $this->components->twoColumnDetail('Granted', (string) count($result->granted));

        $this->components->info($result->changed() ? 'Permissions synchronised.' : 'Permissions already up to date.');

        return self::SUCCESS;
    }
}
