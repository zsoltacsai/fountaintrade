<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $vat_rate_code
 * @property int $rate_basis_points
 * @property string $billingo_vat_code
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BillingoVatMapping extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_billingo_vat_mappings';

    protected $fillable = [
        'vat_rate_code',
        'rate_basis_points',
        'billingo_vat_code',
    ];

    protected function casts(): array
    {
        return [
            'rate_basis_points' => 'integer',
        ];
    }
}
