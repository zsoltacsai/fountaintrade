<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

final readonly class LegacyProviderOverrides
{
    public const string AUDIT_ACTION = 'invoicing.legacy_providers.override_changed';

    public const string SOURCE = 'invoicing.legacy-providers';

    public function __construct(
        private ManagesFeatureFlags $flags,
        private PlatformAdministration $platform,
        private TenantContext $tenants,
        private AuditLog $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function grant(Authenticatable $administrator, ?int $tenantId, string $reason): void
    {
        $scope = $this->scope($administrator, $tenantId);

        $this->flags->set(FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG, $scope, true, $this->origin($administrator, $reason));
        $this->record($administrator, $tenantId, 'granted', $reason);
    }

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function revoke(Authenticatable $administrator, ?int $tenantId, string $reason): void
    {
        $scope = $this->scope($administrator, $tenantId);

        $this->flags->forget(FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG, $scope, $this->origin($administrator, $reason));
        $this->record($administrator, $tenantId, 'revoked', $reason);
    }

    private function scope(Authenticatable $administrator, ?int $tenantId): FeatureScope
    {
        if (! $this->platform->isAdministrator($administrator)) {
            throw new AuthorizationException('Only a platform administrator can override the hiding of the legacy invoice providers.');
        }

        if ($tenantId === null) {
            return FeatureScope::platform();
        }

        if (! $this->tenants->exists((string) $tenantId)) {
            throw new InvalidArgumentException('Unknown tenant.');
        }

        return FeatureScope::tenant((string) $tenantId);
    }

    private function origin(Authenticatable $administrator, string $reason): FeatureChangeOrigin
    {
        return new FeatureChangeOrigin('platform-admin:'.$administrator->getAuthIdentifier(), self::SOURCE, $reason);
    }

    private function record(Authenticatable $administrator, ?int $tenantId, string $state, string $reason): void
    {
        $this->audit->record(new AuditEntry(
            action: self::AUDIT_ACTION,
            tenantId: $tenantId,
            actorId: (int) $administrator->getAuthIdentifier(),
            actorType: 'platform_admin',
            subjectType: 'feature_flag',
            subjectId: FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG,
            context: ['state' => $state, 'scope' => $tenantId === null ? 'platform' : 'tenant', 'reason' => $reason],
        ));
    }
}
