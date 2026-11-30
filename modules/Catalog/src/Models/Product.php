<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $variants_count
 * @property-read ProductCategory|null $category
 * @property-read HasMany<ProductVariant, $this> $variants
 */
#[Fillable(['sku', 'name', 'type', 'description', 'active', 'category_id'])]
final class Product extends Model
{
    use BelongsToTenant;

    protected $table = 'catalog_products';

    protected static function booted(): void
    {
        self::saving(static function (self $product): void {
            $categoryId = $product->category_id;

            if ($categoryId !== null) {
                ProductCategory::query()->findOrFail($categoryId);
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
        ];
    }

    public function toData(): ProductData
    {
        return new ProductData(
            id: $this->id,
            tenantId: $this->tenant_id,
            sku: $this->sku,
            name: $this->name,
            type: $this->type,
            description: $this->description,
            active: $this->active,
            categoryId: $this->category_id,
        );
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id');
    }
}
