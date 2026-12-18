<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $environment
 * @property string $invoice_number
 * @property string $supplier_tax_number
 * @property string|null $supplier_name
 * @property string|null $supplier_address
 * @property string|null $customer_tax_number
 * @property string|null $customer_name
 * @property CarbonImmutable $issue_date
 * @property CarbonImmutable|null $delivery_date
 * @property CarbonImmutable|null $payment_date
 * @property string|null $payment_method
 * @property string $currency_code
 * @property string $invoice_category
 * @property string $nav_operation
 * @property string|null $original_invoice_number
 * @property int|null $modification_index
 * @property int|null $net_huf_minor
 * @property int|null $vat_huf_minor
 * @property int|null $net_minor
 * @property int|null $vat_minor
 * @property int|null $gross_minor
 * @property string|null $nav_transaction_id
 * @property CarbonImmutable|null $nav_inserted_at
 * @property string|null $raw_path
 * @property string|null $raw_sha256
 * @property string|null $unreadable_reason
 * @property CarbonImmutable $fetched_at
 * @property CarbonImmutable|null $details_fetched_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'environment', 'invoice_number', 'supplier_tax_number', 'supplier_name', 'supplier_address', 'customer_tax_number', 'customer_name',
    'issue_date', 'delivery_date', 'payment_date', 'payment_method', 'currency_code', 'invoice_category', 'nav_operation',
    'original_invoice_number', 'modification_index', 'net_huf_minor', 'vat_huf_minor', 'net_minor', 'vat_minor', 'gross_minor',
    'nav_transaction_id', 'nav_inserted_at', 'raw_path', 'raw_sha256', 'unreadable_reason', 'fetched_at', 'details_fetched_at',
])]
final class IncomingInvoice extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicinghu_incoming_invoices';

    /**
     * @return HasMany<IncomingInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(IncomingInvoiceLine::class, 'incoming_invoice_id')->orderBy('line_number');
    }

    /**
     * @return HasMany<IncomingVatSummary, $this>
     */
    public function vatSummaries(): HasMany
    {
        return $this->hasMany(IncomingVatSummary::class, 'incoming_invoice_id')->orderBy('position');
    }

    protected function casts(): array
    {
        return [
            'issue_date' => 'immutable_date',
            'delivery_date' => 'immutable_date',
            'payment_date' => 'immutable_date',
            'modification_index' => 'integer',
            'net_huf_minor' => 'integer',
            'vat_huf_minor' => 'integer',
            'net_minor' => 'integer',
            'vat_minor' => 'integer',
            'gross_minor' => 'integer',
            'nav_inserted_at' => 'immutable_datetime',
            'fetched_at' => 'immutable_datetime',
            'details_fetched_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
