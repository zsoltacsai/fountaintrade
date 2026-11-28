<?php

declare(strict_types=1);

namespace FountainTrade\Core\Policies;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Models\TenantUser;

final readonly class TenantInvitationPolicy
{
    public function __construct(private TenantContext $tenantContext) {}

    public function viewAny(User $user): bool
    {
        return $this->isActiveTenantMember($user);
    }

    public function create(User $user): bool
    {
        return $this->isActiveTenantMember($user);
    }

    public function delete(User $user, TenantInvitation $invitation): bool
    {
        $activeTenantId = $this->tenantContext->currentTenantId();

        if ($activeTenantId === null || $activeTenantId === '' || (string) $invitation->tenant_id !== $activeTenantId) {
            return false;
        }

        return $this->isActiveTenantMember($user, $activeTenantId);
    }

    private function isActiveTenantMember(User $user, ?string $tenantId = null): bool
    {
        $activeTenantId = $tenantId ?? $this->tenantContext->currentTenantId();

        if ($activeTenantId === null || $activeTenantId === '' || ! ctype_digit($activeTenantId)) {
            return false;
        }

        return TenantUser::query()
            ->where('tenant_id', (int) $activeTenantId)
            ->where('user_id', $user->id)
            ->where('status', TenantMembershipStatus::Active->value)
            ->exists();
    }
}
