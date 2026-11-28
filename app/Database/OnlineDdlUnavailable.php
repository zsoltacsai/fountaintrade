<?php

declare(strict_types=1);

namespace App\Database;

use RuntimeException;
use Throwable;

final class OnlineDdlUnavailable extends RuntimeException
{
    public static function forStatement(string $statement, OnlineAlgorithm $algorithm, Throwable $previous): self
    {
        return new self("The database cannot run this change with {$algorithm->clause()} (no table lock is taken): {$statement}", 0, $previous);
    }

    public static function notAnAlterTable(string $statement): self
    {
        return new self("Only ALTER TABLE statements can be run online: {$statement}");
    }
}
