<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceListTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    /**
     * @return array{int, User}
     */
    private function managerWithDrafts(int $count, string $buyerPrefix = 'Buyer'): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        for ($index = 1; $index <= $count; $index++) {
            $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
                'buyer_name' => sprintf('%s %02d', $buyerPrefix, $index),
            ]))->assertRedirect();
        }

        return [$tenantId, $manager];
    }

    public function test_the_list_is_paginated_newest_first(): void
    {
        [, $manager] = $this->managerWithDrafts(25);

        $first = $this->actingAs($manager)->getJson(route('invoicing.index'))->assertOk();
        $first->assertJsonCount(20, 'invoices')
            ->assertJsonPath('pagination.total', 25)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.page', 1)
            ->assertJsonPath('invoices.0.buyer_name', 'Buyer 25');

        $this->actingAs($manager)->getJson(route('invoicing.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(5, 'invoices')
            ->assertJsonPath('pagination.page', 2)
            ->assertJsonPath('invoices.4.buyer_name', 'Buyer 01');
    }

    public function test_an_out_of_range_or_malformed_page_never_errors(): void
    {
        [, $manager] = $this->managerWithDrafts(2);

        $this->actingAs($manager)->getJson(route('invoicing.index', ['page' => 99]))->assertOk()->assertJsonCount(0, 'invoices');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['page' => 'abc', 'search' => ['x']]))
            ->assertOk()
            ->assertJsonPath('pagination.page', 1)
            ->assertJsonCount(2, 'invoices');
    }

    public function test_the_search_matches_the_buyer_and_treats_wildcards_literally(): void
    {
        [, $manager] = $this->managerWithDrafts(3, 'Alpha');
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => '100% Beta_Kft']));

        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => 'alpha 02']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('filters.search', 'alpha 02');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => '%']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.buyer_name', '100% Beta_Kft');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => 'a_b']))
            ->assertOk()
            ->assertJsonCount(0, 'invoices');
    }

    public function test_a_backslash_in_the_search_is_matched_literally(): void
    {
        [, $manager] = $this->managerWithDrafts(1, 'Plain');
        $path = 'Path\\_x Kft';
        $trailing = 'Trailing\\';
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => $path]));
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => $trailing]));

        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => '\\_']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.buyer_name', $path);
        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => $trailing]))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.buyer_name', $trailing);
        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => 'Plain\\']))
            ->assertOk()
            ->assertJsonCount(0, 'invoices');
    }

    public function test_the_requested_page_is_capped_without_failing(): void
    {
        [, $manager] = $this->managerWithDrafts(1);

        $this->actingAs($manager)->getJson(route('invoicing.index', ['page' => 99999999]))
            ->assertOk()
            ->assertJsonPath('pagination.page', 1000)
            ->assertJsonCount(0, 'invoices');
    }

    public function test_the_status_filter_only_accepts_known_statuses(): void
    {
        [, $manager] = $this->managerWithDrafts(2);
        Invoice::withoutTenantScope()->orderBy('id')->first()?->forceFill(['status' => 'issued', 'invoice_number' => 'EXAMPLE-1'])->save();

        $this->actingAs($manager)->getJson(route('invoicing.index', ['status' => 'issued']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('filters.status', 'issued');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['status' => 'draft']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['status' => 'nonsense']))
            ->assertOk()
            ->assertJsonCount(2, 'invoices')
            ->assertJsonPath('filters.status', '');
        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => 'EXAMPLE-1']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices');
    }

    public function test_search_and_pages_never_cross_the_tenant_boundary(): void
    {
        [$tenantA, $managerA] = $this->managerWithDrafts(1, 'Shared');
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => 'Shared Foreign']));

        $this->actingAs($managerB)->getJson(route('invoicing.index', ['search' => 'Shared']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.buyer_name', 'Shared Foreign')
            ->assertJsonPath('pagination.total', 1);
        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->getJson(route('invoicing.index', ['search' => 'Shared']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.buyer_name', 'Shared 01');
    }

    public function test_listing_the_invoices_records_an_access_entry_without_buyer_values(): void
    {
        [$tenantId, $manager] = $this->managerWithDrafts(2, 'Secretive');

        $this->actingAs($manager)->getJson(route('invoicing.index', ['search' => 'Secretive']))->assertOk();

        $row = DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->where('subject_type', 'invoicing_invoice')->latest('id')->first();

        $this->assertNotNull($row);
        $this->assertSame($tenantId, (int) $row->tenant_id);
        $this->assertSame($manager->id, (int) $row->actor_id);
        $this->assertStringContainsString('invoice_management', (string) $row->context);
        $this->assertStringContainsString('"count":2', (string) $row->context);
        $this->assertStringNotContainsString('Secretive', (string) $row->context);
    }
}
