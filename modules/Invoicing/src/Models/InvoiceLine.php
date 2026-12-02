<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $invoice_id
 * @property string $description
 * @property string $quantity
 * @property int $unit_price_net
 * @property int $vat_rate_basis_points
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property string|null $unit
 * @property string|null $vat_rate_code
 * @property string $vat_treatment
 */
#[Fillable([
    'invoice_id',
    'description',
    'quantity',
    'unit_price_net',
    'vat_rate_basis_points',
    'net_total',
    'vat_total',
    'gross_total',
    'unit',
    'vat_rate_code',
    'vat_treatment',
])]
final class InvoiceLine extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_invoice_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_net' => 'integer',
            'vat_rate_basis_points' => 'integer',
            'net_total' => 'integer',
            'vat_total' => 'integer',
            'gross_total' => 'integer',
        ];
    }

    public function toData(): InvoiceLineData
    {
        return new InvoiceLineData(
            id: $this->id,
            description: $this->description,
            quantity: $this->quantity,
            unitPriceNet: $this->unit_price_net,
            vatRateBasisPoints: $this->vat_rate_basis_points,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            unit: $this->unit,
            vatRateCode: $this->vat_rate_code,
            vatTreatment: VatTreatment::tryFrom($this->vat_treatment) ?? VatTreatment::Unclassified,
        );
    }
}
