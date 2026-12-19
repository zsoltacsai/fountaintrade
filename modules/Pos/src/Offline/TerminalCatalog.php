<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Settings\PosSettings;

final readonly class TerminalCatalog
{
    public const int PAGE_SIZE = 500;

    public const int RESUME_LAG_SECONDS = 120;

    public function __construct(
        private ProductCatalog $products,
        private VatRateResolver $vatRates,
        private TenantDirectory $tenants,
        private LocationDirectory $locations,
        private PosSettings $settings,
        private FeatureFlags $features,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function page(Device $device, ?CarbonImmutable $updatedAfter, ?int $afterId, int $limit = self::PAGE_SIZE): array
    {
        $tenant = $this->tenants->find($device->tenant_id);
        $currency = $tenant === null ? 'HUF' : $tenant->summary->currencyCode;
        $country = $tenant === null ? 'HU' : $tenant->summary->countryCode;
        $location = $this->locations->find($device->location_id);
        $limit = max(1, min($limit, self::PAGE_SIZE));
        $products = $this->products->changedSince($updatedAfter, $afterId, $limit);
        $last = $products === [] ? null : $products[array_key_last($products)];
        $complete = count($products) < $limit;
        $horizon = CarbonImmutable::now()->subSeconds(self::RESUME_LAG_SECONDS);

        return [
            'products' => array_map($this->product(...), $products),
            'next' => $complete || $last === null ? null : [
                'updated_after' => $last->updatedAt?->toIso8601String(),
                'after_id' => $last->id,
            ],
            'resume' => $complete && $last !== null ? $this->resume($last, $horizon) : null,
            'complete' => $complete,
            'currency' => [
                'code' => $currency,
                'fraction_digits' => Currency::of($currency)->fractionDigits,
            ],
            'vat_rates' => array_map($this->vatRate(...), $this->vatRates->forCountry($country)),
            'location' => $location === null ? null : [
                'id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
            ],
            'settings' => [
                'sale_sound' => $this->features->active('pos.sale-sound', new FeatureContext($device->tenant_id))
                    && $this->settings->enabled(PosSettings::SALE_SOUND),
                'receipt_email' => $this->features->active('pos.receipt-email', new FeatureContext($device->tenant_id)),
                'mobile_count' => $this->features->active('pos.mobile-count', new FeatureContext($device->tenant_id)),
                'customer_display' => $this->features->active('pos.customer-display', new FeatureContext($device->tenant_id)),
                'document_kind' => $this->settings->documentKind()->value,
            ],
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{updated_after: string|null, after_id: int|null}
     */
    private function resume(ProductData $last, CarbonImmutable $horizon): array
    {
        if ($last->updatedAt === null || $last->updatedAt <= $horizon) {
            return ['updated_after' => $last->updatedAt?->toIso8601String(), 'after_id' => $last->id];
        }

        return ['updated_after' => $horizon->toIso8601String(), 'after_id' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function product(ProductData $product): array
    {
        $basis = $product->salePriceGross !== null ? 'gross' : ($product->salePriceNet !== null ? 'net' : null);
        $price = $basis === 'gross' ? $product->salePriceGross : $product->salePriceNet;

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit,
            'barcodes' => $product->barcodes(),
            'price' => $price?->majorAmount(),
            'price_basis' => $basis,
            'vat_rate_code' => $product->vatRateCode,
            'active' => $product->active && ! $product->archived,
            'updated_at' => $product->updatedAt?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vatRate(VatRateData $rate): array
    {
        return [
            'code' => $rate->code,
            'rate_basis_points' => $rate->rateBasisPoints,
            'treatment' => $rate->treatment->value,
            'name_hu' => $rate->nameHu,
            'name_en' => $rate->nameEn,
        ];
    }
}
