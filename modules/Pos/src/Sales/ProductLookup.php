<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Pos\Contracts\InvalidSale;

final readonly class ProductLookup
{
    public const int RESULT_LIMIT = 10;

    public const int MIN_TERM_LENGTH = 2;

    private const int CANDIDATE_LIMIT = 30;

    public function __construct(
        private TillGate $gate,
        private ProductCatalog $products,
        private LocationDirectory $locations,
        private StockLedger $ledger,
    ) {}

    /**
     * @return array{status: LookupStatus, product: array<string, mixed>|null}
     *
     * @throws InvalidSale
     */
    public function byCode(string $code, int $locationId, string $locale): array
    {
        $this->gate->authorize();
        $this->assertSellableLocation($locationId);

        $code = trim($code);

        if ($code === '') {
            return ['status' => LookupStatus::Unknown, 'product' => null];
        }

        $product = $this->products->findByBarcode($code) ?? $this->products->findBySku($code);

        if ($product === null) {
            return ['status' => LookupStatus::Unknown, 'product' => null];
        }

        if (! self::sellable($product)) {
            return ['status' => LookupStatus::Inactive, 'product' => null];
        }

        return ['status' => LookupStatus::Found, 'product' => $this->present($product, $locationId, $locale)];
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws InvalidSale
     */
    public function search(string $term, int $locationId, string $locale): array
    {
        $this->gate->authorize();
        $this->assertSellableLocation($locationId);

        $term = trim($term);

        if (mb_strlen($term) < self::MIN_TERM_LENGTH) {
            return [];
        }

        $candidates = array_values(array_filter(
            $this->products->search($term, self::CANDIDATE_LIMIT),
            self::sellable(...),
        ));

        usort($candidates, static fn (ProductData $a, ProductData $b): int => self::rank($a, $term) <=> self::rank($b, $term));

        return array_map(
            fn (ProductData $product): array => $this->present($product, $locationId, $locale),
            array_slice($candidates, 0, self::RESULT_LIMIT),
        );
    }

    private static function sellable(ProductData $product): bool
    {
        return $product->active && ! $product->archived;
    }

    private static function rank(ProductData $product, string $term): int
    {
        $needle = mb_strtolower($term);

        if (mb_strtolower($product->sku) === $needle || in_array($term, $product->barcodes(), true)) {
            return 0;
        }

        return str_starts_with(mb_strtolower($product->name), $needle) || str_starts_with(mb_strtolower($product->sku), $needle) ? 1 : 2;
    }

    /**
     * @throws InvalidSale
     */
    private function assertSellableLocation(int $locationId): void
    {
        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidSale::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidSale::inactiveLocation();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ProductData $product, int $locationId, string $locale): array
    {
        $basis = $product->salePriceGross !== null ? 'gross' : ($product->salePriceNet !== null ? 'net' : null);
        $price = $basis === 'gross' ? $product->salePriceGross : $product->salePriceNet;

        return [
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit,
            'barcode' => $product->primaryBarcode,
            'price' => $price?->majorAmount(),
            'price_basis' => $basis,
            'price_formatted' => $price instanceof Money ? $price->format($locale) : null,
            'vat_rate_code' => $product->vatRateCode,
            'stock' => $this->ledger->level($locationId, $product->id)->quantity ?? '0',
        ];
    }
}
