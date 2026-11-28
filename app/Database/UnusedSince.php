<?php

declare(strict_types=1);

namespace App\Database;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class UnusedSince
{
    public function __construct(public string $version) {}
}
