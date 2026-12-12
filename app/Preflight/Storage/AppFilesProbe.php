<?php

declare(strict_types=1);

namespace App\Preflight\Storage;

interface AppFilesProbe
{
    public function run(string $disk): ProbeOutcome;
}
