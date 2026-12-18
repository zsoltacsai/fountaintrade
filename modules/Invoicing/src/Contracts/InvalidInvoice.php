<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use RuntimeException;

final class InvalidInvoice extends RuntimeException
{
    private function __construct(public readonly string $reason, public readonly ?string $reference = null)
    {
        parent::__construct($reason);
    }

    public static function unknownTenant(): self
    {
        return new self('unknown_tenant');
    }

    public static function unknownInvoice(): self
    {
        return new self('unknown_invoice');
    }

    public static function emptyLines(): self
    {
        return new self('empty_lines');
    }

    public static function invalidLine(): self
    {
        return new self('invalid_line');
    }

    public static function invalidVatTreatment(): self
    {
        return new self('invalid_vat_treatment');
    }

    public static function amountOutOfRange(): self
    {
        return new self('amount_out_of_range');
    }

    public static function alreadyIssued(): self
    {
        return new self('already_issued');
    }

    public static function operationKeyConflict(): self
    {
        return new self('operation_key_conflict');
    }

    public static function missingSellerProfile(): self
    {
        return new self('missing_seller_profile');
    }

    public static function providerUnavailable(): self
    {
        return new self('provider_unavailable');
    }

    public static function issuanceBlocked(): self
    {
        return new self('issuance_blocked');
    }

    public static function foreignCurrencyUnavailable(): self
    {
        return new self('foreign_currency_unavailable');
    }

    public static function exchangeRateUnavailable(string $cause): self
    {
        return new self('exchange_rate_unavailable', $cause);
    }

    public static function legacyProviderRetired(): self
    {
        return new self('legacy_provider_retired');
    }

    public static function invalidPdf(): self
    {
        return new self('invalid_pdf');
    }

    public static function pdfAlreadyStored(): self
    {
        return new self('pdf_already_stored');
    }

    public static function originalNotIssued(): self
    {
        return new self('original_not_issued');
    }

    public static function originalCancelled(): self
    {
        return new self('original_cancelled');
    }

    public static function originalModified(): self
    {
        return new self('original_modified');
    }

    public static function correctionInProgress(): self
    {
        return new self('correction_in_progress');
    }

    public static function notUncertain(): self
    {
        return new self('not_uncertain');
    }

    public static function providerRejected(string $reference): self
    {
        return new self('provider_rejected', $reference);
    }
}
