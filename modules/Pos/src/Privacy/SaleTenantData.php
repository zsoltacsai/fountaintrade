<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Pos\Models\Sale;

final readonly class SaleTenantData implements TenantDataEraser
{
    public function priority(): int
    {
        return 50;
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $sales = Sale::query()->withoutGlobalScopes()->where('tenant_id', $tenantId);
        $retained = (clone $sales)->count();
        $cleared = (clone $sales)->whereNotNull('note')->update(['note' => null]);

        return new ErasureOutcome(
            'pos_sales',
            anonymized: $cleared,
            retained: $retained,
            retentionBasis: $retained > 0 ? SalePersonalDataEraser::RETENTION_BASIS : null,
        );
    }
}
