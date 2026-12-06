<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;

final readonly class GrantEligibility
{
    public function __construct(
        private TenantDirectory $tenants,
        private TenantPermissions $permissions,
        private ManagesTenantContext $context,
    ) {}

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public function problems(User $user, int $tenantId, array $scopes): array
    {
        $problems = [];

        if ($user->email_verified_at === null) {
            $problems[] = 'email_unverified';
        }

        $tenant = $this->tenants->find($tenantId);

        if ($tenant === null) {
            return [...$problems, 'tenant_not_found'];
        }

        if (! in_array($tenant->summary->status, [TenantStatus::Active, TenantStatus::Trial], true)) {
            $problems[] = 'tenant_not_active';
        }

        $granted = $this->context->runAs($tenantId, function () use ($user, $scopes): ?array {
            $this->permissions->forget();

            if ($this->permissions->rolesFor($user) === []) {
                return null;
            }

            return $this->effectiveScopes($user, $scopes);
        });

        if ($granted === null) {
            return [...$problems, 'not_active_member'];
        }

        foreach (array_diff($scopes, $granted) as $scope) {
            $problems[] = 'missing_permission:'.$scope;
        }

        return $problems;
    }

    public function forgetPermissions(): void
    {
        $this->permissions->forget();
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public function effectiveScopes(User $user, array $scopes): array
    {
        $effective = [];

        foreach ($scopes as $scope) {
            $case = PrivateApiScope::tryFrom($scope);

            if ($case !== null && $this->permissions->allows($user, $case->permission())) {
                $effective[] = $scope;
            }
        }

        return $effective;
    }
}
