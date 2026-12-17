<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Reporting;

use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class NavPayloadStore
{
    public function store(int $tenantId, string $requestId, string $xml): ?string
    {
        $path = sprintf('tenants/%d/invoicing-hu/nav/%s.xml', $tenantId, $requestId);

        try {
            $written = Storage::disk($this->disk())->put($path, $xml, ['visibility' => 'private', 'ContentType' => 'application/xml']);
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

    private function disk(): string
    {
        return (string) config('invoicing-hu.nav.payload_disk', 's3');
    }
}
