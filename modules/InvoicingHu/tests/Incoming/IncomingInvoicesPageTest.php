<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesIncomingInvoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class IncomingInvoicesPageTest extends TestCase
{
    use PreparesIncomingInvoices;
    use RefreshDatabase;

    public function test_the_list_page_carries_the_invoices_the_filters_and_the_sync_state(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'supplierName' => 'Alfa Kft.', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'BBB-2', 'supplierName' => 'Béta Zrt.', 'issueDate' => '2026-12-05']);
        $this->incomingSync($tenantId);

        $this->actingAs($owner)->get(route('invoicing.hu.incoming.index', ['q' => 'Béta', 'category' => 'normal']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('invoicing/hu/incoming/Index')
                ->has('invoices.data', 1)
                ->where('invoices.data.0.invoice_number', 'BBB-2')
                ->where('invoices.data.0.fraction_digits', 0)
                ->where('invoices.meta.total', 1)
                ->where('filters.q', 'Béta')
                ->where('filters.category', 'normal')
                ->where('filters.issued_from', '')
                ->where('status.environment', 'test')
                ->where('status.invoices', 2)
                ->where('status.runs.0.status', 'ok')
                ->where('setup_issue', null)
                ->where('can_sync', true)
                ->where('keys_url', '/app/invoicing/hu/nav-keys')
                ->missing('invoices.data.0.raw_path'));
    }

    public function test_the_list_page_is_read_only_for_the_accountant(): void
    {
        [, $accountant] = $this->incomingTenant(role: SystemRole::Accountant);

        $this->actingAs($accountant)->get(route('invoicing.hu.incoming.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('invoicing/hu/incoming/Index')->where('can_sync', false));
    }

    public function test_the_list_page_names_the_missing_keys_without_any_nav_call(): void
    {
        [, $owner] = $this->incomingTenant(credentials: false);

        $this->actingAs($owner)->get(route('invoicing.hu.incoming.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('setup_issue', 'credentials_missing')->has('invoices.data', 0));

        Http::assertNothingSent();
    }

    public function test_the_list_page_carries_the_missing_query_right_of_the_last_run(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->missingQueryRight = true;
        $this->incomingSync($tenantId);

        $this->actingAs($owner)->get(route('invoicing.hu.incoming.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('setup_issue', null)
                ->where('status.runs.0.status', 'failed')
                ->where('status.runs.0.error_code', 'INVALID_USER_RELATION')
                ->where('status.runs.0.error_message', (string) __('invoicing-hu::incoming.run_errors.missing_right')));
    }

    public function test_the_detail_page_carries_the_supplier_the_lines_and_the_vat_summary(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01', 'lines' => [
            ['description' => 'Konzultáció', 'net' => '1000.00', 'rate' => '0.2700'],
            ['description' => 'Utazás', 'net' => '240.00', 'rate' => '0.0500'],
        ]]);
        $this->incomingSync($tenantId);
        $id = IncomingInvoice::query()->value('id');

        $this->actingAs($owner)->get(route('invoicing.hu.incoming.show', $id))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('invoicing/hu/incoming/Show')
                ->where('invoice.invoice_number', 'AAA-1')
                ->where('invoice.supplier_name', 'Beszállító Kft.')
                ->where('invoice.supplier_address', '1051 Budapest, Fő utca 12')
                ->where('invoice.nav_operation', 'create')
                ->where('invoice.has_details', true)
                ->has('invoice.lines', 2)
                ->has('invoice.vat_summary', 2)
                ->where('invoice.gross_minor', 1522)
                ->where('index_url', '/app/invoicing/hu/incoming-invoices')
                ->missing('invoice.raw_path')
                ->missing('invoice.raw_sha256'));
    }

    public function test_the_detail_page_of_another_tenant_is_not_found_and_the_json_view_stays(): void
    {
        [$first, $firstOwner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($first);
        $id = IncomingInvoice::query()->value('id');
        [$second, $secondOwner] = $this->incomingTenant(fake: $fake);
        $this->incomingSync($second);

        $this->switchTenant($second);
        $this->actingAs($secondOwner)->get(route('invoicing.hu.incoming.show', $id))->assertNotFound();

        $this->switchTenant($first);
        $this->actingAs($firstOwner)->getJson(route('invoicing.hu.incoming.show', $id))->assertOk()->assertJsonPath('data.supplier_address', '1051 Budapest, Fő utca 12');
    }

    public function test_the_pages_are_closed_without_the_flag_the_permission_or_a_login(): void
    {
        [, $cashier] = $this->incomingTenant(role: SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('invoicing.hu.incoming.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('invoicing.hu.incoming.show', 1))->assertForbidden();

        [, $owner] = $this->incomingTenant(flag: false);
        $this->actingAs($owner)->get(route('invoicing.hu.incoming.index'))->assertNotFound();
        $this->actingAs($owner)->get(route('invoicing.hu.incoming.show', 1))->assertNotFound();
    }
}
