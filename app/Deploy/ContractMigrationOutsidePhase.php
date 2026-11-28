<?php

declare(strict_types=1);

namespace App\Deploy;

use RuntimeException;

final class ContractMigrationOutsidePhase extends RuntimeException
{
    public static function for(string $migration): self
    {
        return new self("The contract migration {$migration} only runs in the contract phase: php artisan ft:migrate --contract");
    }
}
