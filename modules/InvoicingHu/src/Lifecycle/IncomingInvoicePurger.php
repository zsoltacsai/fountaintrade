<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\InvoicingHu\Incoming\IncomingPayloadStore;
use Illuminate\Support\Facades\DB;

final readonly class IncomingInvoicePurger implements TenantDataPurger
{
    public function __construct(private IncomingPayloadStore $payloads) {}

    public function module(): string
    {
        return 'invoicing-hu';
    }

    public function purge(int $tenantId): int
    {
        $this->payloads->forgetTenant($tenantId);

        return DB::transaction(static fn (): int => DB::table('invoicinghu_incoming_invoice_lines')->where('tenant_id', $tenantId)->delete()
            + DB::table('invoicinghu_incoming_vat_summary')->where('tenant_id', $tenantId)->delete()
            + DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $tenantId)->delete()
            + DB::table('invoicinghu_incoming_sync_runs')->where('tenant_id', $tenantId)->delete());
    }
}
