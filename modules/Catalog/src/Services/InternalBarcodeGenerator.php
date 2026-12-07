<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class InternalBarcodeGenerator
{
    public const string PREFIX = '200';

    private const int MAX_SEQUENCE = 999_999_999;

    public function __construct(private TenantContext $tenants) {}

    public function next(): string
    {
        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);

        return DB::connection()->transaction(function () use ($tenantId): string {
            DB::table('catalog_barcode_sequences')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'last_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $value = (int) DB::table('catalog_barcode_sequences')->where('tenant_id', $tenantId)->lockForUpdate()->value('last_value');

            do {
                $value++;

                if ($value > self::MAX_SEQUENCE) {
                    throw new InternalBarcodeExhausted;
                }

                $code = LinearBarcode::ean13(self::PREFIX.str_pad((string) $value, 9, '0', STR_PAD_LEFT));
            } while (ProductBarcode::query()->where('barcode_key', BarcodeNormalizer::key($code))->exists());

            DB::table('catalog_barcode_sequences')->where('tenant_id', $tenantId)->update(['last_value' => $value, 'updated_at' => now()]);

            return $code;
        });
    }
}
