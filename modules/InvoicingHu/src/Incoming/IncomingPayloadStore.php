<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class IncomingPayloadStore
{
    public function store(int $tenantId, string $environment, string $supplierTaxNumber, string $invoiceNumber, string $xml): ?string
    {
        $compressed = gzencode($xml, 6);

        if ($compressed === false) {
            return null;
        }

        $path = sprintf('%s/%s.xml.gz', $this->directory($tenantId), hash('sha256', $environment."\0".$supplierTaxNumber."\0".$invoiceNumber));

        try {
            $written = Storage::disk($this->disk())->put($path, $compressed, ['visibility' => 'private', 'ContentType' => 'application/gzip']);
        } catch (Throwable) {
            return null;
        }

        return $written === true ? $path : null;
    }

    public function forget(string $path): void
    {
        try {
            Storage::disk($this->disk())->delete($path);
        } catch (Throwable) {
        }
    }

    public function forgetTenant(int $tenantId): void
    {
        try {
            Storage::disk($this->disk())->deleteDirectory($this->directory($tenantId));
        } catch (Throwable) {
        }
    }

    public function directory(int $tenantId): string
    {
        return sprintf('tenants/%d/invoicing-hu/incoming', $tenantId);
    }

    private function disk(): string
    {
        return (string) config('invoicing-hu.incoming.disk', 's3');
    }
}
