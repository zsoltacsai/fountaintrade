<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\OrderOperation;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\QualityCheck;

final readonly class ManufacturingTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public function priority(): int
    {
        return 110;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Bom::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('note')->orWhereNotNull('name'))
            ->orderBy('id')
            ->each(function (Bom $bom) use (&$records): void {
                $records[] = [
                    'id' => $bom->id,
                    'product_id' => $bom->product_id,
                    'version' => $bom->version,
                    'name' => $bom->name,
                    'note' => $bom->note,
                ];
            });

        BomLine::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (BomLine $line) use (&$records): void {
                $records[] = [
                    'id' => $line->id,
                    'bom_id' => $line->bom_id,
                    'note' => $line->note,
                ];
            });

        ProductionOrder::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('note')->orWhereNotNull('close_reason'))
            ->orderBy('id')
            ->each(function (ProductionOrder $order) use (&$records): void {
                $records[] = [
                    'id' => $order->id,
                    'number' => $order->number,
                    'note' => $order->note,
                    'close_reason' => $order->close_reason,
                ];
            });

        QualityCheck::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (QualityCheck $check) use (&$records): void {
                $records[] = [
                    'id' => $check->id,
                    'order_id' => $check->order_id,
                    'note' => $check->note,
                ];
            });

        Completion::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('reason')
            ->orderBy('id')
            ->each(function (Completion $completion) use (&$records): void {
                $records[] = [
                    'id' => $completion->id,
                    'order_id' => $completion->order_id,
                    'reason' => $completion->reason,
                ];
            });

        return new PersonalDataExport('manufacturing_boms', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $cleared = Bom::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->update(['note' => null, 'name' => null, 'actor_id' => null])
            + BomLine::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNotNull('note')->update(['note' => null])
            + ProductionOrder::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->update(['note' => null, 'close_reason' => null, 'actor_id' => null])
            + QualityCheck::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->toBase()->update(['note' => null, 'actor_id' => null])
            + Completion::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->toBase()->update(['reason' => null, 'actor_id' => null])
            + OrderOperation::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->update(['actor_id' => null]);

        return new ErasureOutcome('manufacturing_boms', anonymized: $cleared);
    }
}
