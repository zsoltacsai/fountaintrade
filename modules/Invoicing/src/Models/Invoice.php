<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property InvoiceStatus $status
 * @property string $buyer_name
 * @property string|null $buyer_tax_number
 * @property string $buyer_country_code
 * @property string|null $buyer_postal_code
 * @property string|null $buyer_city
 * @property string|null $buyer_state
 * @property string|null $buyer_address_line
 * @property string|null $buyer_street
 * @property string|null $buyer_house_number
 * @property string|null $buyer_email
 * @property string|null $buyer_eu_vat_number
 * @property BuyerTaxpayerStatus|null $buyer_taxpayer_status
 * @property InvoiceAppearance|null $appearance
 * @property bool $cash_accounting
 * @property string|null $exchange_rate
 * @property string|null $exchange_rate_source
 * @property CarbonImmutable|null $exchange_rate_date
 * @property int|null $tax_total_tax_currency
 * @property string $currency_code
 * @property int $net_total
 * @property int $vat_total
 * @property int $gross_total
 * @property string|null $invoice_number
 * @property InvoiceType|null $invoice_type
 * @property CarbonImmutable|null $issued_at
 * @property int|null $original_invoice_id
 * @property string|null $provider_code
 * @property string|null $provider_invoice_id
 * @property string|null $provider_message_code
 * @property string|null $external_source
 * @property string|null $external_reference
 * @property string|null $external_hash
 * @property string|null $operation_key
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
 * @property CarbonImmutable|null $legal_hold_at
 * @property CarbonImmutable|null $pdf_deleted_at
 * @property array<string, string|int|null>|null $seller_snapshot
 * @property CarbonImmutable|null $fulfillment_date
 * @property CarbonImmutable|null $invoice_date
 * @property CarbonImmutable|null $due_date
 * @property string|null $payment_method
 * @property string|null $language_code
 * @property CarbonImmutable|null $issue_attempted_at
 * @property string|null $note
 * @property int|null $actor_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, InvoiceLine> $lines
 */
#[Fillable([
    'status',
    'buyer_name',
    'buyer_tax_number',
    'buyer_country_code',
    'buyer_postal_code',
    'buyer_city',
    'buyer_state',
    'buyer_address_line',
    'buyer_street',
    'buyer_house_number',
    'buyer_email',
    'buyer_eu_vat_number',
    'buyer_taxpayer_status',
    'appearance',
    'cash_accounting',
    'exchange_rate',
    'exchange_rate_source',
    'exchange_rate_date',
    'tax_total_tax_currency',
    'currency_code',
    'net_total',
    'vat_total',
    'gross_total',
    'note',
    'actor_id',
    'invoice_number',
    'invoice_type',
    'issued_at',
    'original_invoice_id',
    'provider_code',
    'provider_invoice_id',
    'provider_message_code',
    'pdf_path',
    'fulfillment_date',
    'invoice_date',
    'due_date',
    'payment_method',
    'language_code',
    'issue_attempted_at',
])]
final class Invoice extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_invoices';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'invoice_type' => InvoiceType::class,
            'seller_snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
            'fulfillment_date' => 'immutable_date',
            'invoice_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'issue_attempted_at' => 'immutable_datetime',
            'legal_hold_at' => 'immutable_datetime',
            'pdf_deleted_at' => 'immutable_datetime',
            'original_invoice_id' => 'integer',
            'buyer_taxpayer_status' => BuyerTaxpayerStatus::class,
            'appearance' => InvoiceAppearance::class,
            'cash_accounting' => 'boolean',
            'exchange_rate_date' => 'immutable_date',
            'tax_total_tax_currency' => 'integer',
        ];
    }

    /** @return Attribute<int, int> */
    protected function netTotal(): Attribute
    {
        return WideMoneyAttribute::for('net_minor', 'net_total');
    }

    /** @return Attribute<int, int> */
    protected function vatTotal(): Attribute
    {
        return WideMoneyAttribute::for('vat_minor', 'vat_total');
    }

    /** @return Attribute<int, int> */
    protected function grossTotal(): Attribute
    {
        return WideMoneyAttribute::for('gross_minor', 'gross_total');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'invoice_id')->orderBy('id');
    }

    public function toData(): InvoiceData
    {
        return new InvoiceData(
            id: $this->id,
            tenantId: $this->tenant_id,
            status: $this->status,
            buyerName: $this->buyer_name,
            buyerTaxNumber: $this->buyer_tax_number,
            buyerCountryCode: $this->buyer_country_code,
            buyerPostalCode: $this->buyer_postal_code,
            buyerCity: $this->buyer_city,
            buyerState: $this->buyer_state,
            buyerAddressLine: $this->buyer_address_line,
            buyerStreet: $this->buyer_street,
            buyerHouseNumber: $this->buyer_house_number,
            currencyCode: $this->currency_code,
            netTotal: $this->net_total,
            vatTotal: $this->vat_total,
            grossTotal: $this->gross_total,
            note: $this->note,
            actorId: $this->actor_id,
            createdAt: $this->created_at->toImmutable(),
            updatedAt: $this->updated_at->toImmutable(),
            lines: array_values($this->lines
                ->map(static fn (InvoiceLine $line): InvoiceLineData => $line->toData())
                ->all()),
            invoiceNumber: $this->invoice_number,
            type: $this->invoice_type ?? InvoiceType::Normal,
            issuedAt: $this->issued_at?->toImmutable(),
            originalInvoiceId: $this->original_invoice_id,
            providerCode: $this->provider_code,
            providerInvoiceId: $this->provider_invoice_id,
            pdfPath: $this->pdf_deleted_at === null ? $this->pdf_path : null,
            seller: $this->seller_snapshot === null ? null : InvoiceSellerSnapshot::fromArray($this->seller_snapshot),
            fulfillmentDate: $this->fulfillment_date?->toImmutable(),
            dueDate: $this->due_date?->toImmutable(),
            paymentMethod: $this->payment_method,
            languageCode: $this->language_code,
            issueAttemptedAt: $this->issue_attempted_at?->toImmutable(),
            invoiceDate: $this->invoice_date?->toImmutable(),
            buyerEmail: $this->buyer_email,
            buyerEuVatNumber: $this->buyer_eu_vat_number,
            buyerTaxpayerStatus: $this->buyer_taxpayer_status,
            appearance: $this->appearance,
            cashAccounting: (bool) $this->cash_accounting,
            exchangeRate: $this->exchange_rate,
            exchangeRateSource: $this->exchange_rate_source,
            exchangeRateDate: $this->exchange_rate_date?->toImmutable(),
            taxTotalTaxCurrency: $this->tax_total_tax_currency,
            providerMessageCode: $this->provider_message_code,
        );
    }
}
