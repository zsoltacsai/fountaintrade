<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use App\Deploy\ContractPolicy;
use App\Deploy\ReleaseManifest;
use App\Deploy\SemanticVersion;
use FountainTrade\Core\Authorization\PermissionSynchronizer;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class PrunePermissions extends Command
{
    public const string NAME = 'ft:permissions:prune';

    protected $signature = 'ft:permissions:prune
        {--installed= : The version of the installed release}
        {--rollback-target= : The version the deployer would roll back to}
        {--all : Outside production: prune every permission marked with unused_since without the release policy}';

    protected $description = 'Contract step: delete the permissions marked with unused_since whose rollback window is over; keep and report the rest';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        if ($this->option('all') === true) {
            if ($this->laravel->isProduction()) {
                $this->components->error('--all is not allowed in production; pass --installed and --rollback-target.');

                return self::INVALID;
            }

            $policy = null;
        } else {
            try {
                $policy = $this->policy();
            } catch (InvalidArgumentException $exception) {
                $this->components->error($exception->getMessage());

                return self::INVALID;
            }
        }

        $result = $synchronizer->prune($policy);

        foreach ($result->pruned as $permission) {
            $this->components->twoColumnDetail($permission, 'pruned');
        }

        foreach ($result->deferred as $permission => $reason) {
            $this->components->twoColumnDetail($permission, "kept: {$reason}");
        }

        foreach ($result->unmarked as $permission) {
            $this->components->twoColumnDetail($permission, 'kept: not declared and not marked with unused_since');
        }

        $this->line(sprintf('pruned: %d, deferred: %d, unmarked: %d', count($result->pruned), count($result->deferred), count($result->unmarked)));

        return self::SUCCESS;
    }

    private function policy(): ContractPolicy
    {
        $installed = (string) $this->option('installed');
        $rollbackTarget = (string) $this->option('rollback-target');

        if (! SemanticVersion::isValid($installed) || ! SemanticVersion::isValid($rollbackTarget)) {
            throw new InvalidArgumentException('Pruning needs --installed and --rollback-target as semantic versions (or --all outside production).');
        }

        return new ContractPolicy(
            ReleaseManifest::fromFile((string) config('deploy.release_manifest')),
            SemanticVersion::parse($installed),
            SemanticVersion::parse($rollbackTarget),
        );
    }
}
