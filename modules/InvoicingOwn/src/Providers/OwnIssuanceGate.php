<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;

final readonly class OwnIssuanceGate
{
    public const string PERMISSION = 'invoicing.invoices.issue';

    public const string MANAGE_PERMISSION = 'invoicing.own.manage';

    public const string MODULE = 'invoicing-own';

    public function __construct(
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
    ) {}

    public static function profileModule(string $countryCode): string
    {
        return 'invoicing-'.strtolower($countryCode);
    }

    public function packageEntitled(?string $countryCode = null): bool
    {
        if (! $this->entitlements->hasPlan() || ! $this->entitlements->hasModule(self::MODULE)) {
            return false;
        }

        return $countryCode === null || $this->entitlements->hasModule(self::profileModule($countryCode));
    }

    public function actorMayIssue(?int $actorId): bool
    {
        return $this->actorAllowed($actorId, self::PERMISSION);
    }

    public function actorMayManage(?int $actorId): bool
    {
        return $this->actorAllowed($actorId, self::MANAGE_PERMISSION);
    }

    private function actorAllowed(?int $actorId, string $permission): bool
    {
        if ($actorId === null) {
            return false;
        }

        $user = User::query()->find($actorId);

        return $user !== null && $this->permissions->allows($user, $permission);
    }
}
