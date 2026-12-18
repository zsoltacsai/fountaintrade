<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use Illuminate\Support\Facades\Crypt;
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

        $path = sprintf('%s/%s.xml.gz.enc', $this->directory($tenantId), hash('sha256', $environment."\0".$supplierTaxNumber."\0".$invoiceNumber));

        try {
            $written = Storage::disk($this->disk())->put($path, Crypt::encryptString($compressed), ['visibility' => 'private', 'ContentType' => 'application/octet-stream']);
        } catch (Throwable) {
            return null;
        }

        return $written === true ? $path : null;
    }

    public function read(string $path): ?string
    {
        try {
            $stored = Storage::disk($this->disk())->get($path);

            if (! is_string($stored)) {
                return null;
            }

            $xml = gzdecode(Crypt::decryptString($stored));
        } catch (Throwable) {
            return null;
        }

        return $xml === false ? null : $xml;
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
