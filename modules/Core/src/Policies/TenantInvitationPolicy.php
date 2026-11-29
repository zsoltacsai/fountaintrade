<?php

declare(strict_types=1);

namespace FountainTrade\Core\Policies;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\TenantInvitation;

final readonly class TenantInvitationPolicy
{
    public const string PERMISSION = 'core.invitations.manage';

    public function __construct(
        private TenantContext $tenantContext,
        private TenantPermissions $permissions,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->permissions->allows($user, self::PERMISSION);
    }

    public function create(User $user): bool
    {
        return $this->permissions->allows($user, self::PERMISSION);
    }

    public function delete(User $user, TenantInvitation $invitation): bool
    {
        $activeTenantId = $this->tenantContext->currentTenantId();

        if ($activeTenantId === null || (string) $invitation->tenant_id !== $activeTenantId) {
            return false;
        }

        return $this->permissions->allows($user, self::PERMISSION);
    }
}
