<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final readonly class ReceiptProductionGate
{
    public const string PERMISSION = 'invoicing.nav-credentials.manage';

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellers,
        private ReceiptDataGate $gate,
        private TenantPermissions $permissions,
    ) {}

    public function platformEnabled(): bool
    {
        return config('receipt-data.production_enabled') === true;
    }

    /**
     * @return array{0: int, 1: TenantInvoiceProfile}
     *
     * @throws ReceiptProductionRefused
     */
    public function assertMayManage(User $actor): array
    {
        $tenantId = $this->tenants->currentTenantId();
        $profile = $tenantId === null || $tenantId === '' ? null : $this->sellers->current();

        if (
            $profile === null
            || $profile->countryCode !== ReceiptDataGate::COUNTRY
            || ! $this->gate->enabled()
            || ! $this->permissions->allows($actor, self::PERMISSION)
        ) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::UNAVAILABLE);
        }

        return [(int) $tenantId, $profile];
    }

    /**
     * @return array{0: int, 1: TenantInvoiceProfile}
     *
     * @throws ReceiptProductionRefused
     */
    public function assertMayChange(User $actor, #[SensitiveParameter] string $password): array
    {
        $managed = $this->assertMayManage($actor);

        if (! $actor->hasEnabledTwoFactorAuthentication()) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::TWO_FACTOR_REQUIRED);
        }

        if ($password === '' || ! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::PASSWORD_INVALID);
        }

        return $managed;
    }
}
