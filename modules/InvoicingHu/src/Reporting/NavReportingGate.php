<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Reporting;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use Illuminate\Support\Facades\Auth;

final readonly class NavReportingGate
{
    public const string PERMISSION = 'invoicing.invoices.issue';

    public const string MODULE = 'invoicing';

    public function __construct(
        private NavReportingEnvironment $environments,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
    ) {}

    public function blocker(int $tenantId): ?string
    {
        if (! $this->environments->enabled($tenantId)) {
            return 'feature_disabled';
        }

        if (! $this->entitlements->hasPlan() || ! $this->entitlements->hasModule(self::MODULE)) {
            return 'package_not_entitled';
        }

        $user = Auth::user();

        if ($user instanceof User && ! $this->permissions->allows($user, self::PERMISSION)) {
            return 'not_authorized';
        }

        return null;
    }

    /**
     * @throws TaxReportNotSent
     */
    public function assertOpen(int $tenantId): void
    {
        $blocker = $this->blocker($tenantId);

        if ($blocker !== null) {
            throw TaxReportNotSent::retryLater($blocker);
        }
    }
}
