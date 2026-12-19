<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final readonly class FeedGate
{
    public const string FLAG = 'channels.feeds';

    public const string MODULE = 'channels';

    public const string VIEW = 'channels.connections.view';

    public const string MANAGE = 'channels.connections.manage';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    public function open(): bool
    {
        return $this->features->active(self::FLAG) && $this->entitlements->hasModule(self::MODULE);
    }

    public function tenantId(): int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw InvalidFeedOperation::because('missing_tenant');
        }

        return (int) $tenantId;
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function authorize(string $permission): int
    {
        $tenantId = $this->tenantId();

        if (! $this->features->active(self::FLAG)) {
            throw InvalidFeedOperation::because('feature_disabled');
        }

        if (! $this->entitlements->hasModule(self::MODULE)) {
            throw InvalidFeedOperation::because('module_not_entitled');
        }

        Gate::authorize($permission);

        return $tenantId;
    }
}
