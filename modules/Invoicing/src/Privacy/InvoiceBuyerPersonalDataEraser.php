<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class InvoiceBuyerPersonalDataEraser implements PersonalDataEraser
{
    public const string RETENTION_BASIS = 'accounting_records';

    public function __construct(private CustomerDirectory $customers) {}

    public function supports(string $subjectType): bool
    {
        return $subjectType === InvoiceBuyerPersonalDataSource::SUBJECT_TYPE;
    }

    public function priority(): int
    {
        return 50;
    }

    public function erase(PersonalDataSubject $subject): ErasureOutcome
    {
        $taxNumber = $this->customers->find($subject->id)?->taxNumber;

        if ($taxNumber === null || $taxNumber === '') {
            return new ErasureOutcome('invoicing_invoices');
        }

        $retained = Invoice::query()->where('buyer_tax_number', $taxNumber)->count();

        return new ErasureOutcome(
            'invoicing_invoices',
            retained: $retained,
            retentionBasis: $retained > 0 ? self::RETENTION_BASIS : null,
        );
    }
}
