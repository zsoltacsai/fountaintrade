<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Events\TwoFactorReset;
use FountainTrade\Core\Mail\TwoFactorResetMail;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantUser;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Mail;
use Throwable;

final readonly class MemberTwoFactorReset
{
    public function __construct(
        private TenantRoleManager $roles,
        private TenantContext $tenantContext,
        private Dispatcher $events,
        private PlatformAdministration $platform,
        private DatabaseManager $database,
    ) {}

    public function canReset(User $actor, User $member): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        return $tenantId !== null
            && ctype_digit($tenantId)
            && ! $actor->is($member)
            && $member->hasEnabledTwoFactorAuthentication()
            && $this->roles->isActiveMember((int) $tenantId, $member)
            && $this->roles->canManage($actor, $member)
            && ! $this->isSelfServiceOnly((int) $tenantId, $member);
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

        if ($this->isSelfServiceOnly((int) $tenantId, $member)) {
            throw RoleAssignmentException::twoFactorSelfServiceOnly();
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

        $this->notify((int) $tenantId, $member);
    }

    private function isSelfServiceOnly(int $tenantId, User $member): bool
    {
        return $this->platform->isAdministrator($member)
            || $this->hasOtherActiveMembership($tenantId, $member)
            || $this->isOwnerElsewhere($tenantId, $member);
    }

    private function hasOtherActiveMembership(int $tenantId, User $member): bool
    {
        return TenantUser::query()
            ->where('user_id', $member->id)
            ->where('tenant_id', '!=', $tenantId)
            ->where('status', TenantMembershipStatus::Active->value)
            ->exists();
    }

    private function isOwnerElsewhere(int $tenantId, User $member): bool
    {
        $ownerRoleId = Role::query()->system()->where('name', SystemRole::Owner->value)->value('id');

        return $ownerRoleId !== null && $this->database->table('core_model_has_roles')
            ->where('model_id', $member->id)
            ->where('model_type', $member->getMorphClass())
            ->where('role_id', $ownerRoleId)
            ->where('tenant_id', '!=', $tenantId)
            ->exists();
    }

    private function notify(int $tenantId, User $member): void
    {
        try {
            Mail::to($member->email)
                ->locale($member->preferredLocale())
                ->send(new TwoFactorResetMail((string) Tenant::query()->whereKey($tenantId)->value('name')));
        } catch (Throwable $error) {
            report($error);
        }
    }
}
