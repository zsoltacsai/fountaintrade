<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\ReceiptData\Services\ReceiptDataGate;
use Tests\Concerns\InteractsWithTenants;

trait InteractsWithReceiptDataTenants
{
    use InteractsWithTenants {
        tenantWithMember as private tenantWithoutReceiptDataModule;
    }

    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, bool $entitled = true): array
    {
        [$tenantId, $user] = $this->tenantWithoutReceiptDataModule($role);
        $this->app->make(Entitlements::class)->enableModuleForTenant($tenantId, 'pos');

        if ($entitled) {
            $this->app->make(Entitlements::class)->enableModuleForTenant($tenantId, ReceiptDataGate::MODULE);
        }

        return [$tenantId, $user];
    }
}
