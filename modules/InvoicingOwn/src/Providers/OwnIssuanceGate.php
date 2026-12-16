<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;

final readonly class OwnIssuanceGate
{
    public const string PERMISSION = 'invoicing.invoices.issue';

    public const string MODULE = 'invoicing';

    public function __construct(
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
    ) {}

    public function packageEntitled(): bool
    {
        return $this->entitlements->hasPlan() && $this->entitlements->hasModule(self::MODULE);
    }

    public function actorMayIssue(?int $actorId): bool
    {
        if ($actorId === null) {
            return false;
        }

        $user = User::query()->find($actorId);

        return $user !== null && $this->permissions->allows($user, self::PERMISSION);
    }
}
