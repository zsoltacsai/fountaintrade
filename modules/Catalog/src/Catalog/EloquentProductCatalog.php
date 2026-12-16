<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EloquentProductCatalog implements ProductCatalog
{
    public function __construct(private ProductPricing $pricing, private Entitlements $entitlements, private TenantContext $tenantContext) {}

    public function find(int|string $id): ?ProductData
    {
        return $this->data(Product::query()->withTrashed()->with('barcodes')->find($id));
    }

    public function findBySku(string $sku): ?ProductData
    {
        return $this->data(Product::query()->withTrashed()->with('barcodes')->where('sku', $sku)->first());
    }

    public function findByBarcode(string $barcode): ?ProductData
    {
        $canonical = BarcodeNormalizer::canonical($barcode);

        if ($canonical === null) {
            return null;
        }

        $productId = ProductBarcode::query()->where('barcode_key', BarcodeNormalizer::key($canonical))->value('product_id');

        return $productId === null ? null : $this->find($productId);
    }

    public function findMany(array $ids): array
    {
        $unique = array_values(array_unique(array_map(static fn (int|string $id): int => (int) $id, $ids)));

        if ($unique === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk($unique, 500) as $chunk) {
            foreach (Product::query()->withTrashed()->with('barcodes')->whereIn('id', $chunk)->get() as $product) {
                $found[$product->id] = $this->data($product);
            }
        }

        return array_filter($found, static fn (?ProductData $data): bool => $data !== null);
    }

    public function search(string $term, int $limit = 20): array
    {
        $trimmed = trim($term);

        if ($trimmed === '') {
            return [];
        }

        $products = Product::query()->with('barcodes')->matching($trimmed)->orderBy('name')->orderBy('id')->limit(max(1, min($limit, 200)))->get();

        return array_values(array_filter(
            $products->map(fn (Product $product): ?ProductData => $this->data($product))->all(),
            static fn (?ProductData $data): bool => $data !== null,
        ));
    }

    public function changedSince(?CarbonImmutable $since, ?int $afterId = null, int $limit = 500): array
    {
        if (! $this->entitlements->hasModule('catalog')) {
            throw CatalogUnavailable::notEntitled();
        }

        $query = Product::query()->with('barcodes');

        if ($since !== null) {
            $boundary = $since->setTimezone((string) config('app.timezone'));

            $query->withTrashed()->where(static function (Builder $builder) use ($boundary, $afterId): void {
                $builder->where('updated_at', '>', $boundary);

                if ($afterId !== null) {
                    $builder->orWhere(static function (Builder $same) use ($boundary, $afterId): void {
                        $same->where('updated_at', '=', $boundary)->where('id', '>', $afterId);
                    });
                }
            });
        }

        $size = max(1, min($limit, 1000));
        $products = $query->orderBy('updated_at')->orderBy('id')->limit($size)->get();

        $changed = array_values(array_filter(
            $products->map(fn (Product $product): ?ProductData => $this->data($product))->all(),
            static fn (?ProductData $data): bool => $data !== null,
        ));

        if ($since === null) {
            return $changed;
        }

        $merged = [...$changed, ...$this->deletedSince($since, $afterId, $size)];

        usort($merged, static fn (ProductData $left, ProductData $right): int => [$left->updatedAt?->getTimestamp() ?? 0, $left->id] <=> [$right->updatedAt?->getTimestamp() ?? 0, $right->id]);

        return array_slice($merged, 0, $size);
    }

    /**
     * @return list<ProductData>
     */
    private function deletedSince(CarbonImmutable $since, ?int $afterId, int $limit): array
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($tenantId <= 0) {
            return [];
        }

        $timezone = (string) config('app.timezone');
        $boundary = $since->setTimezone($timezone);

        $rows = DB::table('catalog_product_tombstones')
            ->where('tenant_id', $tenantId)
            ->where(static function ($builder) use ($boundary, $afterId): void {
                $builder->where('deleted_at', '>', $boundary);

                if ($afterId !== null) {
                    $builder->orWhere(static function ($same) use ($boundary, $afterId): void {
                        $same->where('deleted_at', '=', $boundary)->where('product_id', '>', $afterId);
                    });
                }
            })
            ->orderBy('deleted_at')
            ->orderBy('product_id')
            ->limit($limit)
            ->get();

        return array_values($rows->map(static fn (object $row): ProductData => new ProductData(
            id: (int) $row->product_id,
            tenantId: $tenantId,
            sku: (string) $row->sku,
            name: (string) $row->name,
            type: ProductType::from((string) $row->type),
            description: null,
            active: false,
            archived: true,
            updatedAt: CarbonImmutable::parse((string) $row->deleted_at, $timezone),
        ))->all());
    }

    private function data(?Product $product): ?ProductData
    {
        return $product?->toData($this->pricing->rate($product->vat_rate_code));
    }
}
