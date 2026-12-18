<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\InvoicingHu\Jobs\SyncIncomingInvoices;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesIncomingInvoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class IncomingInvoicesHttpTest extends TestCase
{
    use PreparesIncomingInvoices;
    use RefreshDatabase;

    public function test_the_list_filters_pages_and_never_exposes_the_stored_file(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'supplier' => '11111111', 'supplierName' => 'Alfa Kft.', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'BBB-2', 'supplier' => '22222222', 'supplierName' => 'Béta Zrt.', 'issueDate' => '2026-12-05']);
        $fake->addInbound(['number' => 'BBB-3', 'supplier' => '22222222', 'supplierName' => 'Béta Zrt.', 'issueDate' => '2026-12-09', 'category' => 'STORNO', 'operation' => 'STORNO', 'original' => 'BBB-2', 'modificationIndex' => 1]);
        $this->incomingSync($tenantId);

        $all = $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.index'))->assertOk();
        $all->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.invoice_number', 'BBB-3')->assertJsonPath('data.2.invoice_number', 'AAA-1');
        $this->assertStringNotContainsString('raw_path', (string) $all->getContent());
        $this->assertStringNotContainsString('raw_sha256', (string) $all->getContent());
        $this->assertStringNotContainsString('tenants/', (string) $all->getContent());

        $this->assertSame(['BBB-2'], $this->numbers($owner, ['q' => 'BBB-2']));
        $this->assertSame(['BBB-3', 'BBB-2'], $this->numbers($owner, ['q' => 'Béta']));
        $this->assertSame(['BBB-3', 'BBB-2'], $this->numbers($owner, ['supplier_tax_number' => '22222222']));
        $this->assertSame(['BBB-2'], $this->numbers($owner, ['issued_from' => '2026-12-02', 'issued_to' => '2026-12-06']));
        $this->assertSame(['BBB-3'], $this->numbers($owner, ['category' => 'storno']));
        $this->assertSame([], $this->numbers($owner, ['q' => '%']));
        $page = $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.index', ['per_page' => 2, 'page' => 2]))->assertOk();
        $page->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.current_page', 2)->assertJsonCount(1, 'data')->assertJsonPath('data.0.invoice_number', 'AAA-1');
    }

    public function test_the_filters_are_validated(): void
    {
        [, $owner] = $this->incomingTenant();

        foreach ([['category' => 'bogus'], ['per_page' => 500], ['supplier_tax_number' => 'abc'], ['issued_from' => '2026-12-05', 'issued_to' => '2026-12-01'], ['issued_from' => '12/01/2026']] as $query) {
            $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.index', $query))->assertUnprocessable();
        }
    }

    public function test_the_details_show_the_lines_and_the_vat_summary(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01', 'lines' => [
            ['description' => 'Konzultáció', 'net' => '1000.00', 'rate' => '0.2700'],
            ['description' => 'Utazás', 'net' => '240.00', 'rate' => '0.0500'],
        ]]);
        $this->incomingSync($tenantId);
        $id = IncomingInvoice::query()->value('id');

        $response = $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.show', $id))->assertOk();

        $response->assertJsonPath('data.invoice_number', 'AAA-1')
            ->assertJsonPath('data.gross_minor', 1522)
            ->assertJsonPath('data.has_details', true)
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.lines.0.description', 'Konzultáció')
            ->assertJsonPath('data.lines.0.vat_rate_bp', 2700)
            ->assertJsonCount(2, 'data.vat_summary')
            ->assertJsonPath('data.vat_summary.1.vat_rate_bp', 500);
        $this->assertStringNotContainsString('raw_path', (string) $response->getContent());
    }

    public function test_another_tenants_invoice_is_not_found_and_not_listed(): void
    {
        [$first, $firstOwner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($first);
        $foreignId = IncomingInvoice::query()->value('id');
        [$second, $secondOwner] = $this->incomingTenant(fake: $fake);
        $this->incomingSync($second);

        $this->switchTenant($second);
        $this->actingAs($secondOwner)->getJson(route('invoicing.hu.incoming.show', $foreignId))->assertNotFound();
        $this->actingAs($secondOwner)->getJson(route('invoicing.hu.incoming.index'))->assertOk()->assertJsonPath('meta.total', 1);

        $this->switchTenant($first);
        $this->actingAs($firstOwner)->getJson(route('invoicing.hu.incoming.show', $foreignId))->assertOk();
    }

    public function test_the_routes_are_closed_without_the_flag_the_package_the_permission_or_a_login(): void
    {
        [, $owner] = $this->incomingTenant(flag: false);
        $this->getJson(route('invoicing.hu.incoming.index'))->assertNotFound();
        $this->incomingTenant();
        $this->getJson(route('invoicing.hu.incoming.index'))->assertNotFound();
        $this->postJson(route('invoicing.hu.incoming.sync'))->assertNotFound();

        foreach ([['get', 'invoicing.hu.incoming.index'], ['get', 'invoicing.hu.incoming.status'], ['get', 'invoicing.hu.incoming.show', 1], ['post', 'invoicing.hu.incoming.sync']] as $route) {
            $this->actingAs($owner)->json($route[0], route($route[1], $route[2] ?? []))->assertNotFound();
        }

        [, $unentitled] = $this->incomingTenant(entitled: false);
        $this->actingAs($unentitled)->getJson(route('invoicing.hu.incoming.index'))->assertForbidden();
        $this->actingAs($unentitled)->postJson(route('invoicing.hu.incoming.sync'))->assertForbidden();

        [, $cashier] = $this->incomingTenant(role: SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('invoicing.hu.incoming.index'))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('invoicing.hu.incoming.status'))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('invoicing.hu.incoming.show', 1))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_the_accountant_may_read_but_not_start_a_run_and_the_manager_may_do_both(): void
    {
        Queue::fake();
        [, $accountant] = $this->incomingTenant(role: SystemRole::Accountant);

        $this->actingAs($accountant)->getJson(route('invoicing.hu.incoming.index'))->assertOk();
        $this->actingAs($accountant)->getJson(route('invoicing.hu.incoming.status'))->assertOk();
        $this->actingAs($accountant)->postJson(route('invoicing.hu.incoming.sync'))->assertForbidden();
        Queue::assertNothingPushed();

        [, $manager] = $this->incomingTenant(role: SystemRole::Manager);
        $this->actingAs($manager)->postJson(route('invoicing.hu.incoming.sync'))->assertStatus(202);
        Queue::assertPushed(SyncIncomingInvoices::class, 1);
    }

    public function test_a_manual_run_is_queued_for_the_current_tenant_with_the_given_period(): void
    {
        Queue::fake();
        [$tenantId, $owner] = $this->incomingTenant();

        $this->actingAs($owner)->postJson(route('invoicing.hu.incoming.sync'), ['from' => '2026-11-01', 'to' => '2026-11-30'])->assertStatus(202)->assertJsonPath('queued', true);

        Queue::assertPushed(SyncIncomingInvoices::class, static fn (SyncIncomingInvoices $job): bool => $job->tenantId === $tenantId && $job->from === '2026-11-01' && $job->to === '2026-11-30' && $job->initiatedBy === 'user' && $job->tenantId() === $tenantId);
    }

    public function test_a_manual_run_without_keys_is_a_clear_422_and_sends_nothing(): void
    {
        Queue::fake();
        [, $owner] = $this->incomingTenant(credentials: false);

        $response = $this->actingAs($owner)->postJson(route('invoicing.hu.incoming.sync'));

        $response->assertUnprocessable()->assertJsonValidationErrors('sync');
        $this->assertStringContainsString('NAV technical user', (string) $response->json('errors.sync.0'));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_a_manual_run_with_an_invalid_period_is_a_422_and_sends_nothing(): void
    {
        Queue::fake();
        [, $owner] = $this->incomingTenant();

        $this->actingAs($owner)->postJson(route('invoicing.hu.incoming.sync'), ['from' => '2026-12-10', 'to' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($owner)->postJson(route('invoicing.hu.incoming.sync'), ['from' => '2030-01-01'])->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->actingAs($owner)->postJson(route('invoicing.hu.incoming.sync'), ['from' => '2020-01-01'])->assertUnprocessable()->assertJsonValidationErrors('sync');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_the_status_shows_the_counts_the_next_start_and_the_recent_runs(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'AAA-2', 'issueDate' => '2026-12-02', 'xml' => '<InvoiceData/>']);
        $this->incomingSync($tenantId);

        $response = $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.status'))->assertOk();

        $response->assertJsonPath('environment', 'test')
            ->assertJsonPath('invoices', 2)
            ->assertJsonPath('pending_details', 0)
            ->assertJsonPath('unreadable', 1)
            ->assertJsonPath('next_start', '2026-12-16')
            ->assertJsonCount(3, 'runs')
            ->assertJsonPath('runs.0.status', 'ok')
            ->assertJsonPath('runs.0.initiated_by', 'command');
        $this->assertNotNull($response->json('last_ok_at'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function numbers(mixed $user, array $query): array
    {
        return array_values(array_map('strval', $this->actingAs($user)->getJson(route('invoicing.hu.incoming.index', $query))->assertOk()->json('data.*.invoice_number') ?? []));
    }
}
