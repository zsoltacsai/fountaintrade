<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $sku
 * @property string $name
 * @property ProductType $type
 * @property string|null $description
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['sku', 'name', 'type', 'description', 'active'])]
final class Product extends Model
{
    use BelongsToTenant;

    protected $table = 'catalog_products';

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
        );
    }
}
