<?php

declare(strict_types=1);

namespace App\Deploy;

use Illuminate\Database\Migrations\Migrator;

final readonly class PendingMigrations
{
    public function __construct(private Migrator $migrator) {}

    public function repositoryExists(): bool
    {
        return $this->migrator->repositoryExists();
    }

    /**
     * @return array<string, string>
     */
    public function files(): array
    {
        $files = $this->migrator->getMigrationFiles([...$this->migrator->paths(), database_path('migrations')]);

        if (! $this->migrator->repositoryExists()) {
            return $files;
        }

        $ran = $this->migrator->getRepository()->getRan();

        return array_filter($files, static fn (string $name): bool => ! in_array($name, $ran, true), ARRAY_FILTER_USE_KEY);
    }
}
