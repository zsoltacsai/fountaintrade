<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Models\StockTake;
use FountainTrade\Inventory\Models\StockTransfer;

final readonly class InventoryTenantData implements TenantPersonalDataSource
{
    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Location::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Location $location) use (&$records): void {
                $records[] = [
                    'record' => 'location',
                    'id' => $location->id,
                    'code' => $location->code,
                    'name' => $location->name,
                    'address_line1' => $location->address_line1,
                    'address_line2' => $location->address_line2,
                    'city' => $location->city,
                    'postal_code' => $location->postal_code,
                ];
            });

        StockMovement::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (StockMovement $movement) use (&$records): void {
                $records[] = [
                    'record' => 'stock_movement',
                    'id' => $movement->id,
                    'location_id' => $movement->location_id,
                    'product_id' => $movement->product_id,
                    'note' => $movement->note,
                    'actor_id' => $movement->actor_id,
                ];
            });

        StockTransfer::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (StockTransfer $transfer) use (&$records): void {
                $records[] = [
                    'record' => 'stock_transfer',
                    'id' => $transfer->id,
                    'note' => $transfer->note,
                    'actor_id' => $transfer->actor_id,
                ];
            });

        StockTake::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (StockTake $take) use (&$records): void {
                $records[] = [
                    'record' => 'stock_take',
                    'id' => $take->id,
                    'location_id' => $take->location_id,
                    'note' => $take->note,
                    'created_by' => $take->created_by,
                    'closed_by' => $take->closed_by,
                ];
            });

        return new PersonalDataExport('inventory', $records);
    }
}
