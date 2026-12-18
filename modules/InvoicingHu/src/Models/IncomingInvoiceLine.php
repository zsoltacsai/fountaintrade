<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $incoming_invoice_id
 * @property int $line_number
 * @property string $description
 * @property string|null $quantity
 * @property string|null $unit
 * @property int|null $vat_rate_bp
 * @property string|null $vat_label
 * @property int $net_minor
 * @property int $vat_minor
 * @property int $gross_minor
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['incoming_invoice_id', 'line_number', 'description', 'quantity', 'unit', 'vat_rate_bp', 'vat_label', 'net_minor', 'vat_minor', 'gross_minor'])]
final class IncomingInvoiceLine extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicinghu_incoming_invoice_lines';

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'vat_rate_bp' => 'integer',
            'net_minor' => 'integer',
            'vat_minor' => 'integer',
            'gross_minor' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
