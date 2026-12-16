<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property string $external_line_id
 * @property string $kind
 * @property string $external_product_id
 * @property string|null $sku
 * @property string $name
 * @property string $quantity
 * @property int $unit_price_net
 * @property int $unit_price_gross
 * @property int|null $vat_rate_basis_points
 * @property int $line_net
 * @property int $line_tax
 * @property int $line_gross
 * @property int|null $link_id
 * @property int|null $product_id
 * @property int|null $stock_movement_id
 */
final class OrderLine extends Model
{
    use BelongsToTenant;

    protected $table = 'channels_order_lines';

    protected $guarded = [];
}
