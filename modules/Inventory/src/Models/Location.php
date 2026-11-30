<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Inventory\Contracts\LocationData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $code
 * @property string $name
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $city
 * @property string|null $postal_code
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'address_line1', 'address_line2', 'city', 'postal_code', 'active'])]
final class Location extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_locations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function toData(): LocationData
    {
        return new LocationData(
            id: $this->id,
            tenantId: $this->tenant_id,
            code: $this->code,
            name: $this->name,
            addressLine1: $this->address_line1,
            addressLine2: $this->address_line2,
            city: $this->city,
            postalCode: $this->postal_code,
            active: $this->active,
        );
    }
}
