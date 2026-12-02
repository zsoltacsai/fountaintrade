<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use RuntimeException;

final readonly class BillingoBuyerFingerprint
{
    public function __construct(private TenantContext $tenantContext) {}

    public function forInvoice(InvoiceData $invoice): string
    {
        $tenantId = $this->tenantContext->currentTenantId();
        $applicationKey = config('app.key');

        if ($tenantId === null || $tenantId === '' || $tenantId !== (string) $invoice->tenantId) {
            throw new RuntimeException('Tenant context is required for Billingo partner mapping.');
        }

        if (! is_string($applicationKey) || $applicationKey === '') {
            throw new RuntimeException('Application encryption key is required for Billingo partner mapping.');
        }

        $snapshot = [
            'name' => $this->normalize($invoice->buyerName),
            'tax_number' => $this->normalize($invoice->buyerTaxNumber),
            'country' => strtoupper(trim($invoice->buyerCountryCode)),
            'postal_code' => $this->normalize($invoice->buyerPostalCode),
            'city' => $this->normalize($invoice->buyerCity),
            'address_line' => $this->normalize($invoice->buyerAddressLine),
            'street' => $this->normalize($invoice->buyerStreet),
            'house_number' => $this->normalize($invoice->buyerHouseNumber),
        ];

        return hash_hmac(
            'sha256',
            $tenantId."\0".json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $applicationKey,
        );
    }

    private function normalize(?string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '');
    }
}
