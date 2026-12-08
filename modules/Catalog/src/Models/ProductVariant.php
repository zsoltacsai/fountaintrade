<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Catalog\Contracts\ProductVariantData;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property string $sku
 * @property string $name
 * @property string|null $size
 * @property string|null $color
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product $product
 */
#[Fillable(['product_id', 'sku', 'name', 'size', 'color', 'active'])]
final class ProductVariant extends Model
{
    use BelongsToTenant;

    protected $table = 'catalog_product_variants';

    protected static function booted(): void
    {
        self::saving(static function (self $variant): void {
            Product::query()->findOrFail($variant->product_id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function toData(): ProductVariantData
    {
        $this->loadMissing('product');

        return new ProductVariantData(
            id: $this->id,
            tenantId: $this->tenant_id,
            productId: $this->product_id,
            sku: $this->sku,
            name: $this->name,
            size: $this->size,
            color: $this->color,
            active: $this->active && ! $this->product->trashed(),
        );
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }
}
