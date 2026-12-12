<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;

final readonly class OrderNumbers
{
    private const string TABLE = 'manufacturing_order_sequences';

    public function __construct(private TenantContext $tenantContext) {}

    public function next(): int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(ProductionOrder::class);
        }

        $tenantId = (int) $tenantId;

        DB::table(self::TABLE)->insertOrIgnore(['tenant_id' => $tenantId, 'next_number' => 1]);

        $number = (int) DB::table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->value('next_number');

        DB::table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->update(['next_number' => $number + 1]);

        return $number;
    }
}
