<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Models;

use FountainTrade\Cash\Contracts\CashRegisterData;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property string $name
 * @property string $currency_code
 * @property bool $active
 */
#[Fillable(['location_id', 'name', 'currency_code', 'active'])]
final class CashRegister extends Model
{
    use BelongsToTenant;

    protected $table = 'cash_registers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function toData(): CashRegisterData
    {
        return new CashRegisterData(
            id: $this->id,
            tenantId: $this->tenant_id,
            locationId: $this->location_id,
            name: $this->name,
            currencyCode: $this->currency_code,
            active: $this->active,
        );
    }
}
