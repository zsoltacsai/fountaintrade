<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class CustomerSearchGate
{
    public const string FLAG = 'pos.customer-search';

    public const string MODULE = 'pos';

    public const string PERMISSION = 'pos.sales.sell';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    public function enabled(): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        return $tenantId !== null && $tenantId !== ''
            && $this->features->active(self::FLAG)
            && $this->entitlements->hasModule(self::MODULE);
    }

    /**
     * @throws AccessDeniedHttpException
     */
    public function authorize(): void
    {
        if (! $this->enabled()) {
            throw new AccessDeniedHttpException(__('core::entitlements.errors.module_not_entitled'));
        }

        Gate::authorize(self::PERMISSION);
    }
}
