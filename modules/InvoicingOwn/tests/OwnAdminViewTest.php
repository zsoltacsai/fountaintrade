<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class OwnAdminViewTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_the_admin_view_lists_the_tenant_queues_the_outages_and_no_buyer_data(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00:00'));
        config(['platform.admins' => ['admin@example.com']]);
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'admin-view-1');
        $this->issueInvoice($tenantId, 'admin-view-2');
        DB::table('invoicing_own_tax_reports')->orderByDesc('id')->limit(1)->update(['status' => TaxReportingState::Halted->value]);
        $scope = 'test:tenant:'.$tenantId;
        DB::table('invoicinghu_nav_outages')->insert([
            'environment' => 'test',
            'tenant_id' => $tenantId,
            'scope_key' => $scope,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::put('invoicing-hu:nav:breaker:'.$scope.':open', now()->getTimestamp(), 600);

        $this->assertStringContainsString('Test Buyer', (string) DB::table('invoicing_own_documents')->value('payload'));

        $response = $this->actingAs($this->admin())->get('/admin/invoicing');

        $response
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/Invoicing')
                ->where('metrics.tax_reports.pending', 1)
                ->where('metrics.tax_reports.halted', 1)
                ->where('metrics.nav.breaker_open', true)
                ->has('tenants', 1)
                ->where('tenants.0.tenant_id', $tenantId)
                ->where('tenants.0.pending', 1)
                ->where('tenants.0.halted', 1)
                ->where('tenants.0.tenant', 'Invoice Store')
                ->has('outages', 1)
                ->where('outages.0.environment', 'test')
                ->where('outages.0.scope', 'tenant')
                ->where('outages.0.tenant_id', $tenantId),
            );

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('Test Buyer', $content);
        $this->assertStringNotContainsString('payload', $content);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
