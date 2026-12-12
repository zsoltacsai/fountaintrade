<?php

declare(strict_types=1);

namespace App\Preflight\Storage;

final readonly class ProbeOutcome
{
    public function __construct(public ?string $failure, public Exposure $exposure) {}
}
