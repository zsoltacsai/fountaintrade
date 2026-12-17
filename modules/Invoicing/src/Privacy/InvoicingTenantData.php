<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Database\DatabaseManager;

final readonly class InvoicingTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public const array ERASED_TABLES = [
        'invoicing_api_calls',
        'invoicing_api_tokens',
        'invoicing_api_grants',
        'invoicing_provider_settings',
        'invoicing_nav_technical_user_settings',
        'invoicing_nav_production_credentials',
        'invoicingmail_deliveries',
        'invoicingmail_events',
        'invoicingmail_blocks',
    ];

    public const array RETAINED_TABLES = [
        'invoicing_invoices',
        'invoicing_invoice_lines',
        'invoicing_number_series',
        'invoicing_api_requests',
    ];

    public function __construct(private DatabaseManager $database) {}

    public function priority(): int
    {
        return 50;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Invoice::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Invoice $invoice) use (&$records): void {
                $records[] = [
                    'id' => $invoice->id,
                    'status' => $invoice->status->value,
                    'invoice_number' => $invoice->invoice_number,
                    'invoice_type' => $invoice->invoice_type?->value,
                    'invoice_date' => $invoice->invoice_date?->toDateString(),
                    'fulfillment_date' => $invoice->fulfillment_date?->toDateString(),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'issued_at' => $invoice->issued_at?->toIso8601String(),
                    'currency_code' => $invoice->currency_code,
                    'net_total' => $invoice->net_total,
                    'vat_total' => $invoice->vat_total,
                    'gross_total' => $invoice->gross_total,
                    'buyer_name' => $invoice->buyer_name,
                    'buyer_tax_number' => $invoice->buyer_tax_number,
                    'buyer_country_code' => $invoice->buyer_country_code,
                    'buyer_postal_code' => $invoice->buyer_postal_code,
                    'buyer_city' => $invoice->buyer_city,
                    'buyer_state' => $invoice->buyer_state,
                    'buyer_address_line' => $invoice->buyer_address_line,
                    'buyer_email' => $invoice->buyer_email,
                    'buyer_eu_vat_number' => $invoice->buyer_eu_vat_number,
                    'provider_code' => $invoice->provider_code,
                    'provider_invoice_id' => $invoice->provider_invoice_id,
                    'pdf_sha256' => $invoice->pdf_sha256,
                    'pdf_stored' => $invoice->pdf_path !== null && $invoice->pdf_deleted_at === null,
                ];
            });

        return new PersonalDataExport('invoicing_invoices', $records, 'The stored PDFs are not part of this file; they stay available for the export window after the erasure (ft:invoicing:export-tenant-pdfs).');
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $deleted = 0;

        foreach (self::ERASED_TABLES as $table) {
            $deleted += $this->database->table($table)->where('tenant_id', $tenantId)->delete();
        }

        $retained = $this->database->table('invoicing_invoices')->where('tenant_id', $tenantId)->count()
            + $this->database->table('invoicing_api_requests')->where('tenant_id', $tenantId)->count();

        return new ErasureOutcome(
            'invoicing',
            deleted: $deleted,
            retained: $retained,
            retentionBasis: $retained > 0 ? InvoiceBuyerPersonalDataEraser::RETENTION_BASIS : null,
        );
    }
}
