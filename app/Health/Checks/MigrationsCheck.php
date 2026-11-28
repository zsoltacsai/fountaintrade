<?php

declare(strict_types=1);

namespace App\Health\Checks;

use App\Deploy\PendingMigrations;
use App\Health\HealthCheck;

final readonly class MigrationsCheck implements HealthCheck
{
    public function __construct(private PendingMigrations $migrations) {}

    public function name(): string
    {
        return 'migrations';
    }

    public function check(): bool
    {
        return $this->migrations->repositoryExists() && $this->migrations->files() === [];
    }
}
