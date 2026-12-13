<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final readonly class ChannelsGate
{
    public const string MODULE = 'channels';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function assert(string $flag): void
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Connection::class);
        }

        if (! $this->features->active($flag)) {
            throw InvalidChannelOperation::because('feature_disabled');
        }

        if (! $this->entitlements->hasModule(self::MODULE)) {
            throw InvalidChannelOperation::because('module_not_entitled');
        }
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function authorize(string $flag, string $permission): void
    {
        $this->assert($flag);

        Gate::authorize($permission);
    }
}
