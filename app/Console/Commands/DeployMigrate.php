<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Deploy\ContractDecision;
use App\Deploy\ContractMigrations;
use App\Deploy\ContractMigrationShape;
use App\Deploy\ContractPhase;
use App\Deploy\ContractPolicy;
use App\Deploy\ContractStatus;
use App\Deploy\DestructiveMigrationGuard;
use App\Deploy\PendingMigrations;
use App\Deploy\ReleaseManifest;
use App\Deploy\SemanticVersion;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use InvalidArgumentException;
use Throwable;

final class DeployMigrate extends Command
{
    public const int REFUSED = 3;

    public const int MANIFEST_INCOMPLETE = 4;

    protected $signature = 'ft:migrate
        {--check : Only analyse the pending migrations}
        {--contract : Run the contract phase (after the old color is stopped) instead of the expand phase}
        {--installed= : Contract phase: the version of the installed release}
        {--rollback-target= : Contract phase: the version the deployer would roll back to}
        {--all : Contract phase outside production: run every marked contract migration without the release policy}';

    protected $description = 'Run the expand phase (no destructive change) or the contract phase (marked contract migrations only)';

    public function handle(
        DestructiveMigrationGuard $guard,
        PendingMigrations $pending,
        ContractMigrations $contracts,
        ContractPhase $phase,
        Migrator $migrator,
    ): int {
        if ($this->option('contract') === true) {
            return $this->contract($guard, $pending, $contracts, $phase, $migrator, $this->option('all') === true);
        }

        $freshDatabase = ! $migrator->repositoryExists() || $migrator->getRepository()->getRan() === [];
        $violations = $guard->violations();

        if ($violations !== []) {
            $this->components->error('Destructive migration refused: drop and rename belong to a later contract release.');

            foreach ($violations as $migration => $statements) {
                $this->components->twoColumnDetail($migration, implode('; ', $statements));
            }

            return self::REFUSED;
        }

        $this->components->info('The pending migrations are expand-only.');

        if ($this->option('check') === true) {
            return self::SUCCESS;
        }

        $status = $this->call('migrate', ['--force' => true, '--no-interaction' => true]);

        if ($status !== self::SUCCESS) {
            return $status;
        }

        if ($freshDatabase && $contracts->files() !== []) {
            $this->components->info('Fresh database: the contract migrations are applied to reach the final schema.');

            $status = $this->contract($guard, $pending, $contracts, $phase, $migrator, true);

            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        return $this->runSteps('deploy.expand_commands', 'Expand step');
    }

    /**
     * @param  array<string, string|bool>  $arguments
     */
    private function runSteps(string $configKey, string $label, array $arguments = []): int
    {
        $commands = config($configKey, []);

        foreach (is_array($commands) ? $commands : [] as $command) {
            if (! is_string($command) || $command === '') {
                continue;
            }

            $this->components->info("{$label}: {$command}");

            $status = $this->call($command, [...$arguments, '--no-interaction' => true]);

            if ($status !== self::SUCCESS) {
                $this->components->error("{$label} failed: {$command}");

                return $status;
            }
        }

        return self::SUCCESS;
    }

    private function contract(
        DestructiveMigrationGuard $guard,
        PendingMigrations $pending,
        ContractMigrations $contracts,
        ContractPhase $phase,
        Migrator $migrator,
        bool $withoutReleasePolicy,
    ): int {
        if ($withoutReleasePolicy && $this->option('all') === true && $this->laravel->isProduction()) {
            $this->components->error('--all is not allowed in production; the deployer passes --installed and --rollback-target.');

            return self::INVALID;
        }

        if (! $migrator->repositoryExists() || $pending->files() !== []) {
            $this->components->error('Contract phase refused: the expand migrations must run first.');

            return self::REFUSED;
        }

        $decisions = $this->analyse($guard, $contracts);
        $refused = array_filter($decisions, static fn (ContractDecision $decision): bool => $decision->status === ContractStatus::Refused);

        if ($refused !== []) {
            $this->components->error('Contract phase refused: every contract migration needs #[UnusedSince], must be analysable and must remove exactly one element idempotently.');
            $this->report($refused);

            return self::REFUSED;
        }

        $manifest = null;

        if (! $withoutReleasePolicy) {
            try {
                [$manifest, $installed, $rollbackTarget] = $this->releaseContext();
            } catch (InvalidArgumentException $exception) {
                $this->components->error($exception->getMessage());

                return self::INVALID;
            }

            $applied = $this->appliedMarkings($contracts);
            $missing = $decisions === [] && $applied === [] ? [] : self::missingReleases($manifest, [
                $installed,
                $rollbackTarget,
                ...array_values(array_filter(array_map(static fn (ContractDecision $decision): ?SemanticVersion => $decision->unusedSince, $decisions))),
                ...$applied,
            ]);

            if ($missing !== []) {
                $this->report($decisions);
                $this->components->error('The release manifest is incomplete; no contract migration runs until it lists: '.implode(', ', $missing));
                $this->line('manifest incomplete: '.implode(', ', $missing));
                $this->line('due: 0');

                return self::MANIFEST_INCOMPLETE;
            }

            $policy = new ContractPolicy($manifest, $installed, $rollbackTarget);
            $decisions = array_map(
                static fn (ContractDecision $decision): ContractDecision => $policy->decide($decision->migration, $decision->path, $decision->unusedSince ?? SemanticVersion::parse('0.0.0')),
                $decisions,
            );
        }

        $this->report($decisions);

        $due = array_values(array_map(
            static fn (ContractDecision $decision): string => $decision->path,
            array_filter($decisions, static fn (ContractDecision $decision): bool => $decision->status === ContractStatus::Due),
        ));

        $this->line(sprintf('due: %d', count($due)));

        if ($this->option('check') === true) {
            return $this->reportFloor($manifest, $contracts) ? self::SUCCESS : self::MANIFEST_INCOMPLETE;
        }

        if ($due === []) {
            return $this->reportFloor($manifest, $contracts) ? $this->runContractCommands($withoutReleasePolicy) : self::MANIFEST_INCOMPLETE;
        }

        $migrator->setOutput($this->output);

        try {
            $phase->run(static function () use ($migrator, $due): void {
                $migrator->runPending($due, ['pretend' => false, 'step' => false]);
            });
        } catch (Throwable $exception) {
            $this->components->error(sprintf('Contract migration failed (%s); the remaining ones are retried by the next deploy.', $exception::class));
            $this->reportFloor($manifest, $contracts);

            return self::FAILURE;
        }

        return $this->reportFloor($manifest, $contracts) ? $this->runContractCommands($withoutReleasePolicy) : self::MANIFEST_INCOMPLETE;
    }

    private function runContractCommands(bool $withoutReleasePolicy): int
    {
        if ($withoutReleasePolicy && $this->option('all') !== true) {
            return self::SUCCESS;
        }

        $arguments = $withoutReleasePolicy
            ? ['--all' => true]
            : ['--installed' => (string) $this->option('installed'), '--rollback-target' => (string) $this->option('rollback-target')];

        return $this->runSteps('deploy.contract_commands', 'Contract step', $arguments);
    }

    /**
     * @return list<ContractDecision>
     */
    private function analyse(DestructiveMigrationGuard $guard, ContractMigrations $contracts): array
    {
        $decisions = [];

        foreach ($contracts->pending() as $migration => $path) {
            $statements = $guard->analyse($path);

            if (in_array(DestructiveMigrationGuard::UNANALYSABLE, $statements, true)) {
                $decisions[] = new ContractDecision($migration, $path, ContractStatus::Refused, DestructiveMigrationGuard::UNANALYSABLE);

                continue;
            }

            $unusedSince = $contracts->marking($path);
            $shapeProblem = ContractMigrationShape::problem($statements);

            if ($unusedSince === null) {
                $decisions[] = new ContractDecision($migration, $path, ContractStatus::Refused, 'missing or invalid #[UnusedSince(\'X.Y.Z\')]');
            } elseif ($shapeProblem !== null) {
                $decisions[] = new ContractDecision($migration, $path, ContractStatus::Refused, $shapeProblem);
            } else {
                $decisions[] = new ContractDecision($migration, $path, ContractStatus::Due, "UnusedSince {$unusedSince->value}", $unusedSince);
            }
        }

        return $decisions;
    }

    /**
     * @return array{ReleaseManifest, SemanticVersion, SemanticVersion}
     */
    private function releaseContext(): array
    {
        $installed = (string) $this->option('installed');
        $rollbackTarget = (string) $this->option('rollback-target');

        if (! SemanticVersion::isValid($installed) || ! SemanticVersion::isValid($rollbackTarget)) {
            throw new InvalidArgumentException('The contract phase needs --installed and --rollback-target as semantic versions (or --all outside production).');
        }

        return [
            ReleaseManifest::fromFile((string) config('deploy.release_manifest')),
            SemanticVersion::parse($installed),
            SemanticVersion::parse($rollbackTarget),
        ];
    }

    /**
     * @param  list<SemanticVersion>  $versions
     * @return list<string>
     */
    private static function missingReleases(ReleaseManifest $manifest, array $versions): array
    {
        $missing = [];

        foreach ($versions as $version) {
            if ($manifest->position($version) === null) {
                $missing[$version->value] = $version->value;
            }
        }

        return array_values($missing);
    }

    /**
     * @return list<SemanticVersion>
     */
    private function appliedMarkings(ContractMigrations $contracts): array
    {
        $applied = [];

        foreach ($contracts->applied() as $path) {
            $unusedSince = $contracts->marking($path);

            if ($unusedSince !== null) {
                $applied[] = $unusedSince;
            }
        }

        return $applied;
    }

    /**
     * @param  array<array-key, ContractDecision>  $decisions
     */
    private function report(array $decisions): void
    {
        foreach ($decisions as $decision) {
            $this->components->twoColumnDetail($decision->migration, "{$decision->status->value}: {$decision->reason}");
        }
    }

    private function reportFloor(?ReleaseManifest $manifest, ContractMigrations $contracts): bool
    {
        if ($manifest === null) {
            return true;
        }

        try {
            $floor = ContractPolicy::rollbackFloor($manifest, $this->appliedMarkings($contracts));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('manifest incomplete: '.$exception->getMessage());

            return false;
        }

        if ($floor !== null) {
            $this->line("rollback floor: {$floor->value}");
        }

        return true;
    }
}
