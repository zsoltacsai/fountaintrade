<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Models\Invoice;

final readonly class InvoicePdfLocation
{
    public const string PLATFORM_PREFIX = 'platform/invoices/';

    public function __construct(
        private PlatformInvoiceRetention $retention,
        private PlatformObjectLock $objectLock,
    ) {}

    public function disk(): string
    {
        return (string) config('invoicing.pdf.disk', 's3');
    }

    public function pathFor(Invoice $invoice, string $sha256): string
    {
        return $this->directory($invoice).$sha256.'.pdf';
    }

    public function legacyPathFor(Invoice $invoice, string $sha256): string
    {
        return $this->legacyDirectory($invoice).$sha256.'.pdf';
    }

    public function owns(Invoice $invoice, string $path): bool
    {
        return str_starts_with($path, $this->directory($invoice)) || str_starts_with($path, $this->legacyDirectory($invoice));
    }

    /**
     * @return array<string, mixed>
     */
    public function putOptions(Invoice $invoice): array
    {
        $options = ['visibility' => 'private', 'ContentType' => 'application/pdf'];

        if (! $this->retention->isPlatformTenant($invoice->tenant_id)) {
            return $options;
        }

        $this->objectLock->assertValid();

        if (! $this->objectLock->enabled()) {
            return $options;
        }

        return [
            ...$options,
            'params' => [
                'ContentType' => 'application/pdf',
                'ObjectLockMode' => $this->objectLock->mode(),
                'ObjectLockRetainUntilDate' => $this->objectLock->retainUntil(($invoice->invoice_date ?? $invoice->created_at)->toDateString())->toDateTimeImmutable(),
            ],
        ];
    }

    private function directory(Invoice $invoice): string
    {
        return $this->retention->isPlatformTenant($invoice->tenant_id)
            ? sprintf('%s%d/', self::PLATFORM_PREFIX, $invoice->id)
            : $this->legacyDirectory($invoice);
    }

    private function legacyDirectory(Invoice $invoice): string
    {
        return sprintf('tenants/%d/invoices/%d/', $invoice->tenant_id, $invoice->id);
    }
}
