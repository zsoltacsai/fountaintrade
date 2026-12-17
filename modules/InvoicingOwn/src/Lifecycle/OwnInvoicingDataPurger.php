<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class OwnInvoicingDataPurger implements TenantDataPurger
{
    public function module(): string
    {
        return 'invoicing-own';
    }

    public function purge(int $tenantId): int
    {
        $paths = DB::table('invoicing_own_exports')->where('tenant_id', $tenantId)->whereNotNull('file_path')->pluck('file_path')->filter(static fn (mixed $path): bool => is_string($path) && $path !== '');

        if ($paths->isNotEmpty()) {
            Storage::disk((string) config('invoicing-own.exports.disk'))->delete($paths->values()->all());
        }

        return DB::table('invoicing_own_exports')->where('tenant_id', $tenantId)->delete()
            + DB::table('invoicing_own_settings')->where('tenant_id', $tenantId)->delete();
    }
}
