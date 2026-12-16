<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthManager;

final readonly class ReceiptDataGate
{
    public const string MODULE = 'receipt-data';

    public const string FLAG = 'receipt-data.enyugta';

    public const string COUNTRY = 'HU';

    public const string PERMISSION = 'invoicing.invoices.manage';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
        private TenantPermissions $permissions,
        private AuthManager $auth,
        private TenantDirectory $tenants,
    ) {}

    /**
     * @throws MissingTenantContext
     */
    public function enabled(): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(ReceiptSubmission::class);
        }

        return $this->features->active(self::FLAG)
            && $this->entitlements->hasModule(self::MODULE)
            && $this->tenants->find((int) $tenantId)?->summary->countryCode === self::COUNTRY;
    }

    /**
     * @throws ReceiptSubmissionBlocked
     * @throws AuthorizationException
     * @throws MissingTenantContext
     */
    public function assertMayRequest(?int $userId): void
    {
        $this->assertEnabled();

        if ($userId === null) {
            throw new AuthorizationException;
        }

        $guard = config('auth.defaults.guard');
        $provider = config('auth.guards.'.(is_string($guard) ? $guard : 'web').'.provider');
        $user = $this->auth->createUserProvider(is_string($provider) ? $provider : null)?->retrieveById($userId);

        if ($user === null || ! $this->permissions->allows($user, self::PERMISSION)) {
            throw new AuthorizationException;
        }
    }

    /**
     * @throws ReceiptSubmissionBlocked
     * @throws MissingTenantContext
     */
    public function assertSystemCaller(): void
    {
        $this->assertEnabled();
    }

    /**
     * @throws ReceiptSubmissionBlocked
     * @throws MissingTenantContext
     */
    private function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw ReceiptSubmissionBlocked::because(['module_unavailable']);
        }
    }
}
