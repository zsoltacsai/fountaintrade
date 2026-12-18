<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;

final readonly class IncomingInvoiceGate
{
    public const string FLAG = 'invoicing-hu.incoming-invoices';

    public const string MODULE = 'invoicing-nav-incoming';

    public const string VIEW = 'invoicing.incoming-invoices.view';

    public const string SYNC = 'invoicing.incoming-invoices.sync';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
    ) {}

    public function blocker(int $tenantId, ?User $actor = null, ?string $permission = null): ?string
    {
        if (! $this->features->active(self::FLAG, new FeatureContext($tenantId))) {
            return IncomingSyncRefused::FEATURE_DISABLED;
        }

        if (! $this->entitlements->hasPlan() || ! $this->entitlements->hasModule(self::MODULE)) {
            return IncomingSyncRefused::PACKAGE_NOT_ENTITLED;
        }

        if ($actor !== null && $permission !== null && ! $this->permissions->allows($actor, $permission)) {
            return IncomingSyncRefused::NOT_AUTHORIZED;
        }

        return null;
    }

    /**
     * @throws IncomingSyncRefused
     */
    public function assertOpen(int $tenantId, ?User $actor = null, ?string $permission = null): void
    {
        $blocker = $this->blocker($tenantId, $actor, $permission);

        if ($blocker !== null) {
            throw IncomingSyncRefused::because($blocker);
        }
    }
}
