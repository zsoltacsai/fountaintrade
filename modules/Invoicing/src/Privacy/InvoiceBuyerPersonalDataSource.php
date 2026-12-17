<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class InvoiceBuyerPersonalDataSource implements PersonalDataSource
{
    public const string SUBJECT_TYPE = 'customer';

    public function __construct(private CustomerDirectory $customers) {}

    public function supports(string $subjectType): bool
    {
        return $subjectType === self::SUBJECT_TYPE;
    }

    public function exists(PersonalDataSubject $subject): bool
    {
        return false;
    }

    public function collect(PersonalDataSubject $subject): PersonalDataExport
    {
        $taxNumber = $this->customers->find($subject->id)?->taxNumber;

        if ($taxNumber === null || $taxNumber === '') {
            return new PersonalDataExport('invoicing_invoices', [], 'matched_by_tax_number');
        }

        $records = Invoice::query()
            ->where('buyer_tax_number', $taxNumber)
            ->orderBy('id')
            ->get()
            ->map(static fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'status' => $invoice->status->value,
                'buyer_name' => $invoice->buyer_name,
                'buyer_tax_number' => $invoice->buyer_tax_number,
                'buyer_country_code' => $invoice->buyer_country_code,
                'buyer_postal_code' => $invoice->buyer_postal_code,
                'buyer_city' => $invoice->buyer_city,
                'buyer_state' => $invoice->buyer_state,
                'buyer_address_line' => $invoice->buyer_address_line,
                'buyer_email' => $invoice->buyer_email,
                'buyer_eu_vat_number' => $invoice->buyer_eu_vat_number,
                'currency_code' => $invoice->currency_code,
                'gross_total' => $invoice->gross_total,
                'created_at' => $invoice->created_at->toIso8601String(),
            ])
            ->all();

        return new PersonalDataExport('invoicing_invoices', array_values($records), 'matched_by_tax_number');
    }
}
