<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property CustomerType $type
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $tax_number
 * @property string|null $tax_number_key
 * @property string|null $tax_number_claim
 * @property string|null $country_code
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $address_line
 * @property string|null $notes
 * @property bool $active
 * @property string|null $source
 * @property string|null $source_reference
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'type',
    'email',
    'phone',
    'tax_number',
    'tax_number_key',
    'tax_number_claim',
    'country_code',
    'postal_code',
    'city',
    'address_line',
    'notes',
    'active',
])]
final class Customer extends Model
{
    use BelongsToTenant;

    protected $table = 'customers_customers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'active' => 'boolean',
            'anonymized_at' => 'datetime',
        ];
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function toData(): CustomerData
    {
        return new CustomerData(
            id: $this->id,
            tenantId: $this->tenant_id,
            name: $this->name,
            type: $this->type,
            email: $this->email,
            phone: $this->phone,
            taxNumber: $this->tax_number,
            countryCode: $this->country_code,
            postalCode: $this->postal_code,
            city: $this->city,
            addressLine: $this->address_line,
            notes: $this->notes,
            active: $this->active,
        );
    }
}
