<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

final readonly class PermissionSyncResult
{
    /**
     * @param  list<string>  $createdPermissions
     * @param  list<string>  $createdRoles
     * @param  list<string>  $granted
     * @param  list<string>  $revoked
     * @param  list<string>  $prunedPermissions
     */
    public function __construct(
        public array $createdPermissions,
        public array $createdRoles,
        public array $granted,
        public array $revoked,
        public array $prunedPermissions,
    ) {}

    public function changed(): bool
    {
        return $this->createdPermissions !== []
            || $this->createdRoles !== []
            || $this->granted !== []
            || $this->revoked !== []
            || $this->prunedPermissions !== [];
    }
}
