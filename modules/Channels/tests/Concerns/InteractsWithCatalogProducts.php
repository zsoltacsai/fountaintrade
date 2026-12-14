<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Concerns;

use Illuminate\Support\Facades\DB;

trait InteractsWithCatalogProducts
{
    protected function catalogProduct(int $tenantId, string $sku, ?string $barcode = null, bool $archived = false): int
    {
        $id = (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => 'raw_material',
            'description' => null,
            'active' => true,
            'deleted_at' => $archived ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($barcode !== null) {
            DB::table('catalog_product_barcodes')->insert([
                'tenant_id' => $tenantId,
                'product_id' => $id,
                'barcode' => $barcode,
                'barcode_key' => str_pad($barcode, 14, '0', STR_PAD_LEFT),
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }
}
