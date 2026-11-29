<?php

declare(strict_types=1);

namespace App\Modules;

final readonly class ModulePermission
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $name,
        public string $module,
        public string $description = '',
        public array $roles = [],
        public ?string $unusedSince = null,
    ) {}

    public function isRetired(): bool
    {
        return $this->unusedSince !== null;
    }
}
