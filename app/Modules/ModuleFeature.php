<?php

declare(strict_types=1);

namespace App\Modules;

final readonly class ModuleFeature
{
    public function __construct(
        public string $name,
        public string $module,
        public string $description,
        public ?string $since = null,
        public bool $hidden = false,
    ) {}
}
