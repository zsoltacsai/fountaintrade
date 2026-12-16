<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;

final readonly class BillingoPartnerVerifier
{
    public const string MISMATCH = 'partner_data_mismatch';

    public function __construct(private BillingoClient $client) {}

    /**
     * @throws BillingoApiException
     */
    public function mismatch(InvoiceData $invoice, string $partnerId, string $apiKey): ?string
    {
        $partner = $this->client->get($apiKey, 'partners/'.rawurlencode($partnerId))->json();

        if (! is_array($partner) || ! is_string($partner['name'] ?? null)) {
            return self::MISMATCH;
        }

        if ($this->collapse($partner['name']) !== $this->collapse($invoice->buyerName)) {
            return self::MISMATCH;
        }

        $localTax = $this->taxDigits($invoice->buyerTaxNumber);

        if ($localTax === null) {
            return null;
        }

        $remoteTax = $partner['taxcode'] ?? $partner['tax_code'] ?? null;

        return is_string($remoteTax) && $this->taxDigits($remoteTax) === $localTax ? null : self::MISMATCH;
    }

    private function collapse(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    private function taxDigits(?string $taxNumber): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $taxNumber);

        return is_string($digits) && strlen($digits) >= 8 ? substr($digits, 0, 8) : null;
    }
}
