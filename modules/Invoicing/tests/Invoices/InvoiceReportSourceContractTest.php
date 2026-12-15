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

        $totals = $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'))[0];

        $this->assertSame(2, $totals->count);
        $this->assertSame(1200, $totals->netTotal);
        $this->assertSame(324, $totals->vatTotal);
        $this->assertSame(1524, $totals->grossTotal);
    }

    public function test_only_issued_invoices_count_and_storno_invoices_are_reported_separately(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->insertInvoice($tenantId, '2026-12-10 10:00:00', 1000, 270, 1270, 'draft');
        $this->insertInvoice($tenantId, '2026-12-10 10:00:00', 2000, 540, 2540, 'uncertain');
        $this->insertInvoice($tenantId, '2026-12-10 10:00:00', 4000, 1080, 5080);
        $this->insertInvoice($tenantId, '2026-12-11 10:00:00', -4000, -1080, -5080, 'issued', 'storno');
        $this->actAsTenant($tenantId);

        $totals = $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'))[0];

        $this->assertSame([1, 4000, 1080, 5080], [$totals->count, $totals->netTotal, $totals->vatTotal, $totals->grossTotal]);
        $this->assertSame([1, -4000, -1080, -5080], [$totals->stornoCount, $totals->stornoNetTotal, $totals->stornoVatTotal, $totals->stornoGrossTotal]);
    }

    public function test_the_upper_bound_is_exclusive_and_the_instants_are_not_rounded_to_utc_days(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->insertInvoice($tenantId, '2026-12-31 22:59:59', 100, 27, 127);
        $this->insertInvoice($tenantId, '2026-12-31 23:00:00', 200, 54, 254);
        $this->actAsTenant($tenantId);

        $totals = $this->source()->totalsBetween(
            CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Budapest'),
            CarbonImmutable::parse('2027-01-01 00:00:00', 'Europe/Budapest'),
        )[0];

        $this->assertSame(1, $totals->count);
        $this->assertSame(127, $totals->grossTotal);
    }

    public function test_totals_are_reported_per_currency(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->insertInvoice($tenantId, '2026-12-05 10:00:00', 1000, 270, 1270);
        $this->insertInvoice($tenantId, '2026-12-06 10:00:00', 2000, 540, 2540, 'issued', null, 'EUR');
        $this->actAsTenant($tenantId);

        $totals = $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'));

        $this->assertSame([['EUR', 1, 2540], ['HUF', 1, 1270]], array_map(static fn ($row): array => [$row->currencyCode, $row->count, $row->grossTotal], $totals));
    }

    public function test_an_empty_period_yields_no_totals(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->assertSame([], $this->source()->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01')));
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $source = $this->source();

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $source->totalsBetween(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01'));
    }

    private function source(): InvoiceReportSource
    {
        return $this->app->make(InvoiceReportSource::class);
    }

    private function insertInvoice(int $tenantId, string $createdAt, int $net, int $vat, int $gross, string $status = 'issued', ?string $type = null, string $currency = 'HUF'): void
    {
        DB::table('invoicing_invoices')->insert([
            'tenant_id' => $tenantId,
            'status' => $status,
            'invoice_type' => $type,
            'issued_at' => $status === 'issued' ? $createdAt : null,
            'buyer_name' => 'Kiss Anna',
            'buyer_tax_number' => null,
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => null,
            'buyer_city' => null,
            'buyer_address_line' => null,
            'currency_code' => $currency,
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
