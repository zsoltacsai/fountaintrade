<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class TableLocationReferenceGuard implements LocationReferenceGuard
{
    /**
     * @param  list<string>  $references  "table.column" pairs that hold a location id
     */
    public function __construct(private TenantContext $tenantContext, private array $references) {}

    /**
     * @return list<string>
     */
    public function references(): array
    {
        return $this->references;
    }

    public function isReferenced(int $locationId): bool
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null) {
            throw MissingTenantContext::forModel(self::class);
        }

        foreach ($this->references as $reference) {
            [$table, $column] = explode('.', $reference, 2);

            if (DB::table($table)->where('tenant_id', (int) $tenantId)->where($column, $locationId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
