<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

final readonly class PermissionSyncResult
{
    /**
     * @param  list<string>  $createdPermissions
     * @param  list<string>  $createdRoles
     * @param  list<string>  $granted
     */
    public function __construct(
        public array $createdPermissions,
        public array $createdRoles,
        public array $granted,
    ) {}

    public function changed(): bool
    {
        return $this->createdPermissions !== []
            || $this->createdRoles !== []
            || $this->granted !== [];
    }
}
