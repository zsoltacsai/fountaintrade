<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property int|null $parent_category_id
 * @property-read int $products_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read HasMany<Product, $this> $products
 */
#[Fillable(['name', 'parent_category_id'])]
final class ProductCategory extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $table = 'catalog_categories';

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
