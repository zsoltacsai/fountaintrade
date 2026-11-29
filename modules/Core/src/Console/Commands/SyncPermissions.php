<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Authorization\PermissionSynchronizer;
use Illuminate\Console\Command;

final class SyncPermissions extends Command
{
    public const string NAME = 'ft:permissions:sync';

    protected $signature = 'ft:permissions:sync
        {--prune : Also remove undeclared permissions and system-role grants (contract step, run it only after the removal is past the rollback window)}
        {--force : Allow --prune in production}';

    protected $description = 'Create the declared module permissions and the system roles, and grant the declared defaults (idempotent, expand-only without --prune)';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $prune = $this->option('prune') === true;

        if ($prune && $this->laravel->isProduction() && $this->option('force') !== true) {
            $this->components->error('--prune removes grants; in production it needs --force.');

            return self::FAILURE;
        }

        $result = $synchronizer->sync($prune);

        $this->components->twoColumnDetail('Created permissions', (string) count($result->createdPermissions));
        $this->components->twoColumnDetail('Created system roles', (string) count($result->createdRoles));
        $this->components->twoColumnDetail('Granted', (string) count($result->granted));
        $this->components->twoColumnDetail('Revoked', (string) count($result->revoked));
        $this->components->twoColumnDetail('Pruned permissions', (string) count($result->prunedPermissions));

        $this->components->info($result->changed() ? 'Permissions synchronised.' : 'Permissions already up to date.');

        return self::SUCCESS;
    }
}
