<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Deploy\DestructiveMigrationGuard;
use Illuminate\Console\Command;

final class MigrateExpandOnly extends Command
{
    public const int REFUSED = 3;

    protected $signature = 'ft:migrate {--check : Only analyse the pending migrations}';

    protected $description = 'Run the pending migrations, refusing destructive (drop or rename) changes within a release';

    public function handle(DestructiveMigrationGuard $guard): int
    {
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

        return $this->call('migrate', ['--force' => true, '--no-interaction' => true]);
    }
}
