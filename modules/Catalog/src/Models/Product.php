<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $sku
 * @property string $name
 * @property ProductType $type
 * @property string|null $description
 * @property bool $active
 * @property int|null $category_id
 * @property int|null $brand_id
 * @property string|null $unit
 * @property string|null $price_currency
 * @property int|null $sale_price_net
 * @property int|null $sale_price_gross
 * @property int|null $purchase_price_net
 * @property string|null $vat_rate_code
 * @property string|null $image_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read int $variants_count
 * @property-read ProductCategory|null $category
 * @property-read ProductBrand|null $brand
 * @property-read HasMany<ProductVariant, $this> $variants
 * @property-read Collection<int, ProductBarcode> $barcodes
 */
#[Fillable(['sku', 'name', 'type', 'description', 'active', 'category_id', 'brand_id', 'unit', 'price_currency', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate_code'])]
final class Product extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $table = 'catalog_products';

    protected static function booted(): void
    {
        self::saving(static function (self $product): void {
            $categoryId = $product->category_id;

            if ($categoryId !== null && ($product->isDirty('category_id') || ! $product->exists)) {
                ProductCategory::query()->findOrFail($categoryId);
            }

            $brandId = $product->brand_id;

            if ($brandId !== null && ($product->isDirty('brand_id') || ! $product->exists)) {
                ProductBrand::query()->findOrFail($brandId);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'active' => 'boolean',
            'sale_price_net' => 'integer',
            'sale_price_gross' => 'integer',
            'purchase_price_net' => 'integer',
        ];
    }

    public function toData(?VatRateData $rate = null): ProductData
    {
        return new ProductData(
            id: $this->id,
            tenantId: $this->tenant_id,
            sku: $this->sku,
            name: $this->name,
            type: $this->type,
            description: $this->description,
            active: $this->active && ! $this->trashed(),
            categoryId: $this->category_id,
            brandId: $this->brand_id,
            unit: $this->unit,
            primaryBarcode: $this->primaryBarcode(),
            secondaryBarcodes: $this->secondaryBarcodes(),
            salePriceNet: $this->money($this->sale_price_net),
            salePriceGross: $this->money($this->sale_price_gross),
            purchasePriceNet: $this->money($this->purchase_price_net),
            vatRateCode: $this->vat_rate_code,
            vatRateBasisPoints: $rate?->rateBasisPoints,
            vatTreatment: $rate?->treatment,
            archived: $this->trashed(),
            updatedAt: $this->updated_at?->toImmutable(),
            hasImage: $this->image_version !== null,
        );
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '\%_').'%';
        $canonical = BarcodeNormalizer::canonical($term);
        $barcodeKey = $canonical === null ? null : BarcodeNormalizer::key($canonical);

        return $query->where(static function (Builder $inner) use ($like, $barcodeKey): void {
            $inner->where('name', 'like', $like)->orWhere('sku', 'like', $like);

            if ($barcodeKey !== null) {
                $inner->orWhereIn('id', ProductBarcode::query()->where('barcode_key', $barcodeKey)->select('product_id'));
            }
        });
    }

    public function primaryBarcode(): ?string
    {
        return $this->barcodes->firstWhere('is_primary', true)?->barcode;
    }

    /**
     * @return list<string>
     */
    public function secondaryBarcodes(): array
    {
        $barcodes = [];

        foreach ($this->barcodes->where('is_primary', false)->sortBy('id') as $barcode) {
            $barcodes[] = $barcode->barcode;
        }

        return $barcodes;
    }

    /**
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_id');
    }

    private function money(?int $minor): ?Money
    {
        return $minor === null || $this->price_currency === null ? null : Money::ofMinor($minor, $this->price_currency);
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ProductBrand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'brand_id')->withTrashed();
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id');
    }
}
