<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class CatalogDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'catalog_price_history',
        'catalog_product_barcodes',
        'catalog_barcode_sequences',
        'catalog_product_variants',
        'catalog_products',
        'catalog_brands',
        'catalog_categories',
    ];

    public function __construct(private ProductImages $images) {}

    public function module(): string
    {
        return 'catalog';
    }

    public function purge(int $tenantId): int
    {
        $removed = 0;

        if (DB::table('catalog_products')->where('tenant_id', $tenantId)->whereNotNull('image_version')->exists()) {
            $this->images->deleteTenant($tenantId);
        }

        foreach (self::TABLES as $table) {
            do {
                $deleted = DB::table($table)->where('tenant_id', $tenantId)->limit(self::CHUNK)->delete();
                $removed += $deleted;
            } while ($deleted > 0);
        }

        return $removed;
    }
}
