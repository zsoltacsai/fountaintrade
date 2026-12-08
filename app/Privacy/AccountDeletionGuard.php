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
            ->where('status', TenantMembershipStatus::Active->value)
            ->pluck('tenant_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $blocking = [];

        foreach ($tenantIds as $tenantId) {
            $owners = $this->owners->of($tenantId);

            if (count($owners) === 1 && $owners[0]->is($user)) {
                $blocking[] = $tenantId;
            }
        }

        return $blocking;
    }
}
