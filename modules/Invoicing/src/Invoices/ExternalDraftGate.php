<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\ExternalDraftRejected;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

final readonly class ExternalDraftGate
{
    public const string FLAG = 'invoicing.external-drafts';

    public const string MODULE = 'invoicing';

    public const string PERMISSION = 'invoicing.invoices.manage';

    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @throws ExternalDraftRejected
     */
    public function tenantId(): int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Invoice::class);
        }

        if (! $this->features->active(self::FLAG)) {
            throw ExternalDraftRejected::because('feature_disabled');
        }

        if (! $this->entitlements->hasModule(self::MODULE)) {
            throw ExternalDraftRejected::because('module_not_entitled');
        }

        if (Auth::check()) {
            Gate::authorize(self::PERMISSION);
        }

        return (int) $tenantId;
    }
}
