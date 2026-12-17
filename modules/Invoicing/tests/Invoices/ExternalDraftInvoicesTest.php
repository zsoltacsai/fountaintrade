<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Invoicing\Contracts\ExternalDraftInvoices;
use FountainTrade\Invoicing\Contracts\ExternalDraftRejected;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceDraft;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceLine;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\PrivateApiRequest;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ExternalDraftInvoicesTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_it_creates_a_draft_and_never_issues_it(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $result = $this->service()->create($this->draft());

        $this->assertTrue($result->created);
        $this->assertSame(InvoiceStatus::Draft, $result->status);

        $invoice = Invoice::withoutTenantScope()->findOrFail($result->invoiceId);
        $this->assertSame($tenantId, $invoice->tenant_id);
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame(1000, $invoice->net_total);
        $this->assertNull($invoice->invoice_number);
        $this->assertSame('EXT:woo', PrivateApiRequest::query()->firstOrFail()->client_key);
    }

    public function test_a_repeated_request_returns_the_existing_draft(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $first = $this->service()->create($this->draft());
        $second = $this->service()->create($this->draft());

        $this->assertSame($first->invoiceId, $second->invoiceId);
        $this->assertFalse($second->created);
        $this->assertSame(1, Invoice::withoutTenantScope()->count());
        $this->assertSame(1, PrivateApiRequest::query()->count());
    }

    public function test_the_same_reference_with_different_content_is_refused(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->service()->create($this->draft());

        try {
            $this->service()->create($this->draft(buyerName: 'Other Buyer'));
            $this->fail('A conflicting reference must be refused.');
        } catch (ExternalDraftRejected $rejected) {
            $this->assertSame('reference_conflict', $rejected->reason);
        }

        $this->assertSame(1, Invoice::withoutTenantScope()->count());
    }

    public function test_the_same_reference_from_another_source_is_a_separate_draft(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $first = $this->service()->create($this->draft());
        $second = $this->service()->create($this->draft(source: 'other'));

        $this->assertNotSame($first->invoiceId, $second->invoiceId);
        $this->assertTrue($second->created);
    }

    public function test_references_are_isolated_between_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $context = $this->app->make(ManagesTenantContext::class);

        $first = $context->runAs((string) $tenantA, fn () => $this->service()->create($this->draft()));
        $second = $context->runAs((string) $tenantB, fn () => $this->service()->create($this->draft()));
        $foreign = $context->runAs((string) $tenantB, fn () => $this->service()->find('woo', 'order-1'));

        $this->assertNotSame($first->invoiceId, $second->invoiceId);
        $this->assertTrue($second->created);
        $this->assertSame($second->invoiceId, $foreign?->invoiceId);
        $this->assertSame($tenantB, Invoice::withoutTenantScope()->findOrFail($second->invoiceId)->tenant_id);
        $this->assertNull($context->runAs((string) $tenantB, fn () => $this->service()->find('woo', 'order-2')));
    }

    public function test_find_returns_the_draft_or_null(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $created = $this->service()->create($this->draft());

        $this->assertSame($created->invoiceId, $this->service()->find('woo', 'order-1')?->invoiceId);
        $this->assertNull($this->service()->find('woo', 'missing'));
        $this->assertNull($this->service()->find('other', 'order-1'));
    }

    public function test_a_deleted_draft_can_be_created_again(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $first = $this->service()->create($this->draft());
        Invoice::query()->findOrFail($first->invoiceId)->delete();

        $second = $this->service()->create($this->draft());

        $this->assertTrue($second->created);
        $this->assertNotSame($first->invoiceId, $second->invoiceId);
    }

    public function test_an_actor_without_the_manage_permission_is_refused_and_nothing_is_stored(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);
        $this->actingAs($accountant);

        $this->expectException(AuthorizationException::class);

        try {
            $this->service()->create($this->draft());
        } finally {
            $this->assertSame(0, Invoice::withoutTenantScope()->count());
            $this->assertSame(0, PrivateApiRequest::query()->count());
        }
    }

    public function test_a_manager_actor_may_create_a_draft(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $result = $this->service()->create($this->draft());

        $this->assertSame($manager->id, Invoice::withoutTenantScope()->findOrFail($result->invoiceId)->actor_id);
    }

    public function test_a_missing_tenant_context_is_refused(): void
    {
        $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $this->service()->create($this->draft());
    }

    public function test_invalid_input_is_rejected_without_storing_anything(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->assertRejected('validation_failed', $this->draft(buyerName: ''));
        $this->assertRejected('validation_failed', $this->draft(reference: 'bad reference!'));
        $this->assertRejected('validation_failed', $this->draft(lines: []));
        $this->assertRejected('invalid_source', $this->draft(source: 'Bad Source'));
        $this->assertRejected('currency_unsupported', $this->draft(currency: 'EUR'));
        $this->assertSame(0, Invoice::withoutTenantScope()->count());
        $this->assertSame(0, PrivateApiRequest::query()->count());
    }

    private function assertRejected(string $reason, ExternalInvoiceDraft $draft): void
    {
        try {
            $this->service()->create($draft);
            $this->fail('The draft must be rejected: '.$reason);
        } catch (ExternalDraftRejected $rejected) {
            $this->assertSame($reason, $rejected->reason);
        }
    }

    private function service(): ExternalDraftInvoices
    {
        return $this->app->make(ExternalDraftInvoices::class);
    }

    /**
     * @param  list<ExternalInvoiceLine>|null  $lines
     */
    private function draft(
        string $source = 'woo',
        string $reference = 'order-1',
        string $currency = 'HUF',
        string $buyerName = 'Kiss Anna',
        ?array $lines = null,
    ): ExternalInvoiceDraft {
        return new ExternalInvoiceDraft(
            source: $source,
            reference: $reference,
            currency: $currency,
            buyerName: $buyerName,
            buyerCountryCode: 'HU',
            lines: $lines ?? [new ExternalInvoiceLine('Consulting', '1', '1000', 2700)],
            buyerPostalCode: '1051',
            buyerCity: 'Budapest',
            buyerAddressLine: 'Fő utca 1.',
        );
    }
}
