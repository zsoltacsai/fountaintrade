<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Purchasing\Contracts\SupplierData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $tax_number
 * @property string|null $tax_number_key
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $country_code
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $address_line
 * @property string|null $notes
 * @property bool $active
 */
#[Fillable([
    'name',
    'tax_number',
    'tax_number_key',
    'email',
    'phone',
    'country_code',
    'postal_code',
    'city',
    'address_line',
    'notes',
    'active',
])]
final class Supplier extends Model
{
    use BelongsToTenant;

    protected $table = 'purchasing_suppliers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function toData(): SupplierData
    {
        return new SupplierData(
            id: $this->id,
            tenantId: $this->tenant_id,
            name: $this->name,
            taxNumber: $this->tax_number,
            email: $this->email,
            phone: $this->phone,
            countryCode: $this->country_code,
            postalCode: $this->postal_code,
            city: $this->city,
            addressLine: $this->address_line,
            notes: $this->notes,
            active: $this->active,
        );
    }
}
