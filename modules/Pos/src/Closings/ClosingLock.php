<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Pos\Models\Sale;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

final readonly class ClosingLock
{
    public function __construct(
        private DatabaseManager $database,
        private TenantContext $tenantContext,
    ) {}

    public function shared(?string $connection = null): void
    {
        $this->row($connection)->sharedLock()->value('id');
    }

    public function exclusive(?string $connection = null): void
    {
        $this->row($connection)->lockForUpdate()->value('id');
    }

    private function row(?string $connection): Builder
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($tenantId <= 0) {
            throw MissingTenantContext::forModel(Sale::class);
        }

        return $this->database->connection($connection)->table('tenants')->where('id', $tenantId);
    }
}
