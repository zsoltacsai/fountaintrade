<?php

declare(strict_types=1);

namespace FountainTrade\Core\Entitlements;

use Closure;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Database\DatabaseManager;

final readonly class TenantQuotaGate implements QuotaGate
{
    public function __construct(
        private DatabaseManager $database,
        private TenantContext $tenantContext,
        private Entitlements $entitlements,
    ) {}

    public function within(string $limitKey, Closure $currentCount, Closure $write, int $adding = 1): mixed
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId)) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return $this->database->transaction(function () use ($tenantId, $limitKey, $currentCount, $write, $adding): mixed {
            $this->database->table('tenants')->where('id', (int) $tenantId)->lockForUpdate()->first();

            $limit = $this->entitlements->limit($limitKey);
            $projected = $currentCount() + $adding;

            if ($limit !== null && $projected > $limit) {
                throw LimitExceeded::forLimit($limitKey, $limit, $projected);
            }

            return $write();
        });
    }
}
