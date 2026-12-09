<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceReportSourceContractTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_totals_sum_the_period_invoices_of_the_current_tenant_only(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);

        $this->insertInvoice($tenantId, '2026-12-01 00:00:00', 1000, 270, 1270);
        $this->insertInvoice($tenantId, '2026-12-31 23:59:59', 200, 54, 254);
        $this->insertInvoice($tenantId, '2026-11-30 23:59:59', 9999, 0, 9999);
        $this->insertInvoice($tenantId, '2027-01-01 00:00:00', 9999, 0, 9999);
        $this->insertInvoice($otherTenantId, '2026-12-10 10:00:00', 5000, 0, 5000);
        $this->actAsTenant($tenantId);

        $totals = $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

        $this->assertSame(2, $totals->count);
        $this->assertSame(1200, $totals->netTotal);
        $this->assertSame(324, $totals->vatTotal);
        $this->assertSame(1524, $totals->grossTotal);
    }

    public function test_an_empty_period_yields_zero_totals(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $totals = $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

        $this->assertSame([0, 0, 0, 0], [$totals->count, $totals->netTotal, $totals->vatTotal, $totals->grossTotal]);
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $source = $this->source();

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $source->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
    }

    private function source(): InvoiceReportSource
    {
        return $this->app->make(InvoiceReportSource::class);
    }

    private function insertInvoice(int $tenantId, string $createdAt, int $net, int $vat, int $gross): void
    {
        DB::table('invoicing_invoices')->insert([
            'tenant_id' => $tenantId,
            'status' => 'draft',
            'buyer_name' => 'Kiss Anna',
            'buyer_tax_number' => null,
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => null,
            'buyer_city' => null,
            'buyer_address_line' => null,
            'currency_code' => 'HUF',
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'note' => null,
            'actor_id' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
