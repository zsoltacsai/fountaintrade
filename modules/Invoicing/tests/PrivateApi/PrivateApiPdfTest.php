<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PrivateApiPdfTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.7\nexample-invoice\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();

        $this->enablePrivateApi();
        Queue::fake();
        Storage::fake('s3');
    }

    public function test_the_pdf_of_an_own_issued_invoice_is_streamed_privately(): void
    {
        $access = $this->serviceAccess();
        $id = $this->issuedInvoiceWithPdf($access);

        $response = $this->get(self::API.'/invoices/'.$id.'/pdf', $this->bearer($access['raw']));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Request-Id');
        $this->assertSame(self::PDF, $response->getContent());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(
            $id,
            (int) DB::table('invoicing_api_calls')->where('route', 'private-api.invoices.pdf')->value('invoice_id'),
        );
    }

    public function test_a_streamed_pdf_is_recorded_as_a_personal_data_access_of_the_tenant(): void
    {
        $access = $this->serviceAccess();
        $id = $this->issuedInvoiceWithPdf($access);

        $this->get(self::API.'/invoices/'.$id.'/pdf', $this->bearer($access['raw']))->assertOk();

        $row = DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->first();

        $this->assertNotNull($row);
        $this->assertSame($access['tenantId'], (int) $row->tenant_id);
        $this->assertSame('invoicing_invoice', $row->subject_type);
        $this->assertSame((string) $id, $row->subject_id);
        $this->assertSame('system', $row->actor_type);
        $this->assertStringContainsString('private_api', (string) $row->context);
    }

    public function test_a_pdf_that_is_not_available_is_not_recorded_as_an_access(): void
    {
        $access = $this->serviceAccess();
        $draft = $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertCreated()
            ->json('data.id');

        $this->getJson(self::API.'/invoices/'.$draft.'/pdf', $this->bearer($access['raw']))->assertNotFound();

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->count());
    }

    public function test_a_draft_or_an_invoice_without_an_archived_pdf_is_not_available(): void
    {
        $access = $this->serviceAccess();
        $draft = $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertCreated()
            ->json('data.id');

        $this->getJson(self::API.'/invoices/'.$draft.'/pdf', $this->bearer($access['raw']))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'pdf_not_available');
    }

    public function test_the_pdf_belongs_to_the_creating_client_and_tenant_only(): void
    {
        $owner = $this->serviceAccess();
        $id = $this->issuedInvoiceWithPdf($owner);
        $otherClient = $this->serviceAccess(
            clientKey: 'shop-2',
            tenantId: $owner['tenantId'],
            user: $owner['user'],
            grantId: $owner['grant']->id,
        );
        $otherTenant = $this->serviceAccess();

        foreach ([$otherClient, $otherTenant] as $foreign) {
            $this->getJson(self::API.'/invoices/'.$id.'/pdf', $this->bearer($foreign['raw']))
                ->assertNotFound()
                ->assertJsonPath('error.code', 'invoice_not_found');
        }
    }

    public function test_the_read_scope_is_required_for_the_pdf(): void
    {
        $access = $this->serviceAccess(scopes: [PrivateApiScope::InvoicesCreate->value]);
        $id = $this->issuedInvoiceWithPdf($access);

        $this->getJson(self::API.'/invoices/'.$id.'/pdf', $this->bearer($access['raw']))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');
    }

    public function test_the_pdf_is_hidden_from_unauthenticated_callers(): void
    {
        $access = $this->serviceAccess();
        $id = $this->issuedInvoiceWithPdf($access);

        $this->getJson(self::API.'/invoices/'.$id.'/pdf', ['Accept' => 'application/json'])->assertNotFound();
    }

    /**
     * @param  array{tenantId: int, raw: string}  $access
     */
    private function issuedInvoiceWithPdf(array $access): int
    {
        $id = (int) $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertCreated()
            ->json('data.id');
        Invoice::withoutTenantScope()->whereKey($id)->update([
            'status' => InvoiceStatus::Issued->value,
            'invoice_number' => 'EXAMPLE-'.$id,
            'issued_at' => CarbonImmutable::now(),
        ]);
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoicePdfArchive::class)->store(Invoice::query()->findOrFail($id), self::PDF);

        return $id;
    }
}
