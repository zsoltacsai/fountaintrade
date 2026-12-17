<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Invoices\FeatureLegacyProviderPolicy;
use FountainTrade\Invoicing\Invoices\IssueInvoice;
use FountainTrade\Invoicing\Invoices\LegacyProviderOverrides;
use FountainTrade\Invoicing\Invoices\RecordInvoiceProviderResult;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use FountainTrade\Invoicing\Tests\Concerns\StoresInvoicePdfs;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;
use ZipArchive;

final class LegacyProviderIssuingTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;
    use StoresInvoicePdfs;

    protected function setUp(): void
    {
        parent::setUp();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'standard',
            'Általános forgalmi adó',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
        FakeInvoiceProvider::$ready = true;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$whileIssuing = null;
        FakeInvoiceProvider::$stornoFailure = null;
        FakeInvoiceProvider::$issueCalls = 0;
        config([
            'invoicing.providers.fake' => FakeInvoiceProvider::class,
            'invoicing.legacy_provider_codes' => ['fake'],
            'invoicing.development_issuer.enabled' => true,
            'core_privacy.export_disk' => 'exports',
            'platform.admins' => ['admin@example.com'],
        ]);
        Storage::fake('s3');
        Storage::fake('exports');
        Queue::fake();
    }

    public function test_a_new_issue_is_refused_with_a_clear_code_even_with_an_existing_connection_and_allowed_with_the_override(): void
    {
        [$tenantId, $manager, $draft] = $this->connectedDraft();
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $draft->id]), ['operation_key' => $this->key()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice')
            ->assertJsonPath('errors.invoice.0', __('invoicing::invoicing.errors.legacy_provider_retired'));

        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
        $this->assertSame(InvoiceStatus::Draft, $draft->fresh()?->status);

        $this->app->make(LegacyProviderOverrides::class)->grant($this->administrator(), $tenantId, 'Keep the old connection for this tenant');
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-1', 'FAKE-2026-001');

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $draft->id]), ['operation_key' => $this->key()])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'issued');
        $this->assertSame(1, FakeInvoiceProvider::$issueCalls);
    }

    public function test_the_service_entry_refuses_a_new_issue_for_a_job_or_any_other_caller(): void
    {
        [$tenantId, , $draft] = $this->connectedDraft();
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        $this->actAsTenant($tenantId);

        try {
            $this->app->make(IssueInvoice::class)->issue($draft, $this->key(), null);
            $this->fail('A hidden legacy provider must not issue a new invoice.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('legacy_provider_retired', $exception->reason);
        }

        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
    }

    public function test_the_private_api_answers_with_a_specific_error_code(): void
    {
        $this->enablePrivateApi();
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);

        $this->postJson(self::API.'/invoices', $this->apiPayload(['issue' => true]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'legacy_provider_retired');

        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
    }

    public function test_a_process_started_before_the_launch_runs_to_completion(): void
    {
        [$tenantId, $manager, $draft] = $this->connectedDraft();
        $operationKey = $this->key();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $draft->id]), ['operation_key' => $operationKey])
            ->assertOk()->assertJsonPath('invoice.status', 'uncertain');
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);

        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $draft->id]), ['operation_key' => $operationKey])
            ->assertOk()->assertJsonPath('invoice.status', 'uncertain');
        $this->actingAs($manager)->postJson(route('invoicing.reconcile', ['invoice' => $draft->id]))->assertOk();
        $this->app->make(RecordInvoiceProviderResult::class)->record($draft->id, $operationKey, new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-9', 'FAKE-2026-009'));

        $this->actAsTenant($tenantId);
        $this->assertSame(InvoiceStatus::Issued, $draft->fresh()?->status);
        $this->assertSame(1, FakeInvoiceProvider::$issueCalls);
    }

    public function test_issued_invoices_stay_readable_exportable_and_correctable_while_the_provider_is_hidden(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'legacy');
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['provider_code' => 'fake', 'provider_invoice_id' => 'provider-1']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);

        $this->actingAs($manager)->getJson(route('invoicing.index'))->assertOk()->assertJsonFragment(['id' => $invoice->id]);
        $this->actingAs($manager)->get(route('invoicing.pdf', ['invoice' => $invoice->id]))->assertOk();
        $this->actAsTenant($tenantId);
        $totals = $this->app->make(InvoiceReportSource::class)->totalsBetween(CarbonImmutable::now()->subYear(), CarbonImmutable::now()->addYear())[0];
        $this->assertSame(1, $totals->count);
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $invoice->id]))
            ->assertCreated()->assertJsonPath('invoice.invoice_type', 'storno');

        $this->erase($tenantId, $manager);
        $this->assertSame(0, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));
        $files = Storage::disk('exports')->files('tenant-exports/'.$tenantId);
        $this->assertCount(1, $files);
        $file = tempnam(sys_get_temp_dir(), 'ft-test-zip-');
        file_put_contents((string) $file, (string) Storage::disk('exports')->get($files[0]));
        $archive = new ZipArchive;
        $this->assertTrue($archive->open((string) $file));
        $this->assertNotFalse($archive->getFromName('invoice-'.$invoice->id.'.pdf'));
        @unlink((string) $file);
    }

    /**
     * @return array{0: int, 1: User, 2: Invoice}
     */
    private function connectedDraft(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']],
        ]));

        return [$tenantId, $manager, Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->latest('id')->firstOrFail()];
    }

    private function key(): string
    {
        return 'invoice-issue-'.bin2hex(random_bytes(12));
    }

    protected function administrator(): User
    {
        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
