<?php

declare(strict_types=1);

namespace App\Health\Checks;

use App\Health\HealthCheck;
use Illuminate\Database\DatabaseManager;

final readonly class DatabaseCheck implements HealthCheck
{
    public function __construct(private DatabaseManager $database) {}

    public function name(): string
    {
        return 'database';
    }

    public function check(): bool
    {
        return (int) $this->database->connection()->scalar('select 1') === 1;
    }
}
