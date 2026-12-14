<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class InvoicePdfStoreTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.7\ninvoice-content\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
        Storage::fake('s3');
    }

    public function test_the_store_writes_to_the_archive_and_reads_the_same_bytes_back(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($tenantId, $manager);
        $this->actAsTenant($tenantId);

        $stored = $this->store()->store($invoice->id, self::PDF);

        $this->assertSame($invoice->id, $stored->invoiceId);
        $this->assertSame(hash('sha256', self::PDF), $stored->sha256);
        $this->assertSame(strlen(self::PDF), $stored->bytes);
        $this->assertSame(self::PDF, $this->store()->contents($invoice->id));
        Storage::disk('s3')->assertExists(sprintf('tenants/%d/invoices/%d/%s.pdf', $tenantId, $invoice->id, $stored->sha256));
    }

    public function test_the_platform_tenant_keeps_the_platform_prefix_and_other_tenants_the_tenant_prefix(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $platform = $this->issuedInvoice($platformTenant, $platformManager);
        $other = $this->issuedInvoice($otherTenant, $otherManager);
        $hash = hash('sha256', self::PDF);

        $this->actAsTenant($platformTenant);
        $this->store()->store($platform->id, self::PDF);
        $this->actAsTenant($otherTenant);
        $this->store()->store($other->id, self::PDF);

        Storage::disk('s3')->assertExists(sprintf('platform/invoices/%d/%s.pdf', $platform->id, $hash));
        Storage::disk('s3')->assertExists(sprintf('tenants/%d/invoices/%d/%s.pdf', $otherTenant, $other->id, $hash));
    }

    public function test_another_tenants_invoice_cannot_be_stored_or_read(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($tenantId, $manager);
        $this->actAsTenant($otherTenant);

        try {
            $this->store()->store($invoice->id, self::PDF);
            $this->fail('Storing into another tenant must fail.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('unknown_invoice', $exception->reason);
        }

        $this->expectException(InvalidInvoice::class);
        $this->store()->contents($invoice->id);
    }

    public function test_a_deleted_pdf_cannot_be_stored_again(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($tenantId, $manager);
        $this->actAsTenant($tenantId);
        $this->store()->store($invoice->id, self::PDF);
        Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['pdf_deleted_at' => now()]);

        try {
            $this->store()->store($invoice->id, self::PDF);
            $this->fail('A deleted PDF must not be stored again.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('pdf_already_stored', $exception->reason);
        }

        $this->assertNull($this->store()->contents($invoice->id));
    }

    public function test_only_pdf_bytes_of_an_issued_invoice_are_accepted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $issued = $this->issuedInvoice($tenantId, $manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $draft = Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->latest('id')->firstOrFail();

        foreach ([[$issued->id, 'not a pdf'], [$draft->id, self::PDF]] as [$invoiceId, $bytes]) {
            try {
                $this->store()->store($invoiceId, $bytes);
                $this->fail('Invalid input must be rejected.');
            } catch (InvalidInvoice $exception) {
                $this->assertSame('invalid_pdf', $exception->reason);
            }
        }
    }

    public function test_an_invoice_that_is_pending_issue_can_receive_its_pdf_before_the_provider_result_is_recorded(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($tenantId, $manager);
        Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['status' => 'uncertain']);
        $this->actAsTenant($tenantId);

        $stored = $this->store()->store($invoice->id, self::PDF);

        $this->assertSame(hash('sha256', self::PDF), $stored->sha256);
        $this->assertSame(self::PDF, $this->store()->contents($invoice->id));
    }

    public function test_the_store_reads_the_invoice_with_a_lock_before_any_unlocked_read(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($tenantId, $manager);
        $this->actAsTenant($tenantId);
        $invoiceReads = [];
        DB::listen(static function (QueryExecuted $query) use (&$invoiceReads): void {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'invoicing_invoices')) {
                $invoiceReads[] = strtolower($query->sql);
            }
        });

        $this->store()->store($invoice->id, self::PDF);

        $this->assertNotSame([], $invoiceReads);
        $this->assertStringContainsString('for update', $invoiceReads[0]);
        $this->assertSame([], array_values(array_filter($invoiceReads, static fn (string $sql): bool => ! str_contains($sql, 'for update'))));
    }

    private function store(): InvoicePdfStore
    {
        return $this->app->make(InvoicePdfStore::class);
    }

    private function issuedInvoice(int $tenantId, User $manager): Invoice
    {
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $id = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        return Invoice::withoutTenantScope()->findOrFail($id);
    }
}
