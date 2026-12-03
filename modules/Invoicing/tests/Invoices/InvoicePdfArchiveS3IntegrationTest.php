<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('s3')]
final class InvoicePdfArchiveS3IntegrationTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    /** @var list<string> */
    private array $storedPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->storedPaths as $path) {
            Storage::disk('s3')->delete($path);
        }

        parent::tearDown();
    }

    public function test_a_private_s3_invoice_pdf_is_downloadable_only_by_its_tenant(): void
    {
        [$tenantId, $manager, $invoice] = $this->issuedInvoice();
        $contents = "%PDF-1.7\ninvoice-".bin2hex(random_bytes(12))."\n%%EOF";
        $path = $this->app->make(InvoicePdfArchive::class)->store($invoice, $contents);
        $this->storedPaths[] = $path;

        $disk = Storage::disk('s3');

        $this->assertTrue($disk->exists($path));
        $this->assertSame('private', $disk->getVisibility($path));
        $this->assertStringStartsWith(sprintf('tenants/%d/invoices/%d/', $tenantId, $invoice->id), $path);

        $response = $this->actingAs($manager)->get(route('invoicing.pdf', ['invoice' => $invoice->id]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertEqualsCanonicalizing(
            ['no-store', 'private'],
            array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))),
        );
        $this->assertSame($contents, $response->getContent());

        [$otherTenantId, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($otherManager)
            ->get(route('invoicing.pdf', ['invoice' => $invoice->id]))
            ->assertNotFound();
    }

    /**
     * @return array{int, User, Invoice}
     */
    private function issuedInvoice(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());

        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
                'operation_key' => 'invoice-s3-'.bin2hex(random_bytes(12)),
            ])
            ->assertOk();

        return [$tenantId, $manager, Invoice::withoutTenantScope()->findOrFail($invoice->id)];
    }
}
