<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property string|null $price_currency
 * @property int|null $sale_price_net
 * @property int|null $sale_price_gross
 * @property int|null $purchase_price_net
 * @property string|null $vat_rate_code
 * @property string $source
 * @property int|null $actor_id
 * @property int|null $import_run_id
 * @property Carbon|null $created_at
 */
#[Fillable(['product_id', 'price_currency', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate_code', 'source', 'actor_id', 'import_run_id'])]
final class ProductPriceChange extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'catalog_price_history';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_price_net' => 'integer',
            'sale_price_gross' => 'integer',
            'purchase_price_net' => 'integer',
        ];
    }
}
