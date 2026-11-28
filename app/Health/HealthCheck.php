<?php

declare(strict_types=1);

namespace App\Health;

interface HealthCheck
{
    public function name(): string;

    public function check(): bool;
}
