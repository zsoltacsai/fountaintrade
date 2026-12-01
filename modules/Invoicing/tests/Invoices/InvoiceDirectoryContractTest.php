<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InvoiceDirectoryContractTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_find_returns_the_draft_with_lines_for_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());

        $id = (int) Invoice::withoutTenantScope()->value('id');
        $data = $this->app->make(InvoiceDirectory::class)->find($id);

        $this->assertNotNull($data);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame('Kiss Anna', $data->buyerName);
        $this->assertSame(1270, $data->grossTotal);
        $this->assertCount(1, $data->lines);
    }

    public function test_find_returns_null_for_an_invoice_of_another_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload());

        $id = (int) Invoice::withoutTenantScope()->value('id');
        $this->actAsTenant($tenantA);

        $this->assertNull($this->app->make(InvoiceDirectory::class)->find($id));
        $this->assertSame([], $this->app->make(InvoiceDirectory::class)->recent());
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $directory = $this->app->make(InvoiceDirectory::class);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $directory->recent();
    }

    public function test_between_returns_only_the_invoices_of_the_period(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());

        $directory = $this->app->make(InvoiceDirectory::class);
        $today = CarbonImmutable::today();

        $this->assertCount(1, $directory->between($today, $today));
        $this->assertCount(0, $directory->between($today->subDays(7), $today->subDay()));
    }
}
