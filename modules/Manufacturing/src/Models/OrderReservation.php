<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int $location_id
 * @property int $product_id
 * @property string $quantity
 */
#[Fillable(['order_id', 'location_id', 'product_id', 'quantity'])]
final class OrderReservation extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_order_reservations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }
}
