<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Support;

use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Models\CashRegister;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final readonly class CashGate
{
    public const string MODULE = 'cash-management';

    public const string FLAG = 'cash-management.sessions';

    public const string FEATURE = 'cash-management.sessions';

    public const string POS_FEATURE = 'pos.cash-management';

    public const string VIEW = 'cash-management.view';

    public const string MANAGE = 'cash-management.manage';

    public const string MANAGE_REGISTERS = 'cash-management.registers.manage';

    public const string APPROVE_DIFFERENCE = 'cash-management.close.approve-difference';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    public function enabled(): bool
    {
        $this->requireTenant();

        return $this->features->active(self::FLAG)
            && $this->entitlements->hasModule(self::MODULE)
            && $this->entitlements->canUseFeature(self::FEATURE);
    }

    public function enabledForPos(): bool
    {
        return $this->enabled() && $this->entitlements->canUseFeature(self::POS_FEATURE);
    }

    /**
     * @throws CashOperationRejected
     */
    public function assert(): void
    {
        if (! $this->enabled()) {
            throw CashOperationRejected::moduleUnavailable();
        }
    }

    /**
     * @throws CashOperationRejected
     */
    public function authorize(string $permission): void
    {
        $this->assert();

        Gate::authorize($permission);
    }

    private function requireTenant(): void
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(CashRegister::class);
        }
    }
}
