<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;

trait StoresInvoicePdfs
{
    private function storedInvoice(int $tenantId, User $manager, string $marker): Invoice
    {
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $id = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();
        $this->app->make(InvoicePdfArchive::class)->store(Invoice::withoutTenantScope()->findOrFail($id), "%PDF-1.7\ninvoice-".$marker.$id."\n%%EOF");

        return Invoice::withoutTenantScope()->findOrFail($id);
    }

    private function erase(int $tenantId, User $manager): CarbonImmutable
    {
        $lifecycle = $this->app->make(TenantLifecycle::class);
        $lifecycle->requestDeletion($tenantId, $manager->id);
        $this->app->make(ManagesTenantContext::class)->clear();
        $this->assertSame([$tenantId], $lifecycle->purgeDue(CarbonImmutable::now()->addDays(31)));

        $completed = array_values(array_filter($lifecycle->forTenant($tenantId), static fn ($request): bool => $request->completedAt !== null));

        return $completed[0]->completedAt ?? CarbonImmutable::now();
    }
}
