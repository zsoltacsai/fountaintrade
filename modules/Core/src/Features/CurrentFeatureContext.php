<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

final readonly class CurrentFeatureContext
{
    public function __construct(
        private AuthFactory $auth,
        private TenantContext $tenants,
    ) {}

    public function resolve(): FeatureContext
    {
        $userId = $this->auth->guard()->id();

        return new FeatureContext(
            tenantId: $this->tenants->currentTenantId(),
            userId: is_int($userId) || is_string($userId) ? $userId : null,
        );
    }
}
