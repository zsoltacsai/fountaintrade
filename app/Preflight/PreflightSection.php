<?php

declare(strict_types=1);

namespace App\Preflight;

interface PreflightSection
{
    public function name(): string;

    /**
     * @return list<CheckResult>
     */
    public function results(): array;
}
