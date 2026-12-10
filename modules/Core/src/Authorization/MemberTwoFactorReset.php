<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\TwoFactorReset;
use Illuminate\Contracts\Events\Dispatcher;

final readonly class MemberTwoFactorReset
{
    public function __construct(
        private TenantRoleManager $roles,
        private TenantContext $tenantContext,
        private Dispatcher $events,
    ) {}

    public function canReset(User $actor, User $member): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        return $tenantId !== null
            && ctype_digit($tenantId)
            && ! $actor->is($member)
            && $member->hasEnabledTwoFactorAuthentication()
            && $this->roles->isActiveMember((int) $tenantId, $member)
            && $this->roles->canManage($actor, $member);
    }

    public function reset(User $actor, User $member): void
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId) || ! $this->roles->isActiveMember((int) $tenantId, $member)) {
            throw RoleAssignmentException::notAMember();
        }

        if ($actor->is($member)) {
            throw RoleAssignmentException::selfManagement();
        }

        if (! $this->roles->canManage($actor, $member)) {
            throw RoleAssignmentException::memberNotManageable();
        }

        $member->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
            'remember_token' => null,
        ])->save();

        $this->events->dispatch(new TwoFactorReset(
            tenantId: (int) $tenantId,
            userId: (int) $member->getKey(),
            actorId: (int) $actor->getKey(),
            occurredAt: CarbonImmutable::now(),
        ));
    }
}
