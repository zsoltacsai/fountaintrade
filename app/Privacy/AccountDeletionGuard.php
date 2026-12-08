<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use Illuminate\Database\DatabaseManager;

final readonly class AccountDeletionGuard
{
    public function __construct(
        private DatabaseManager $database,
        private TenantOwners $owners,
    ) {}

    /**
     * @return list<int>
     */
    public function tenantsWhereSoleOwner(User $user): array
    {
        $tenantIds = $this->database->table('core_tenant_user')
            ->where('user_id', $user->getKey())
            ->pluck('tenant_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $blocking = [];

        foreach ($tenantIds as $tenantId) {
            $owners = $this->owners->of($tenantId);

            if (! $this->isOwner($user, $owners)) {
                continue;
            }

            $others = array_filter(
                $this->activeOwners($tenantId, $owners),
                static fn (User $owner): bool => ! $owner->is($user),
            );

            if ($others === []) {
                $blocking[] = $tenantId;
            }
        }

        return $blocking;
    }

    /**
     * @param  list<User>  $owners
     */
    private function isOwner(User $user, array $owners): bool
    {
        foreach ($owners as $owner) {
            if ($owner->is($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<User>  $owners
     * @return list<User>
     */
    private function activeOwners(int $tenantId, array $owners): array
    {
        $activeIds = $this->database->table('core_tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('status', TenantMembershipStatus::Active->value)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_filter(
            $owners,
            static fn (User $owner): bool => in_array((int) $owner->getKey(), $activeIds, true),
        ));
    }
}
