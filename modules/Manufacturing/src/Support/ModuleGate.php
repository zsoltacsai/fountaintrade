<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Models\Bom;

final readonly class ModuleGate
{
    public const string MODULE = 'manufacturing';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    public function enabled(string $flag): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Bom::class);
        }

        return $this->features->active($flag) && $this->entitlements->hasModule(self::MODULE);
    }

    public function assert(string $flag): void
    {
        if (! $this->enabled($flag)) {
            throw InvalidProduction::featureDisabled();
        }
    }
}
