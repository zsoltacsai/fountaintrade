<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Documents\CanonicalJson;
use FountainTrade\InvoicingOwn\Documents\OwnCorrectionRequest;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentInput;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnCorrectionTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_storno_is_the_exact_negative_with_its_own_number_from_the_same_series(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-1');

        $result = $this->storno($tenantId, $original, 'storno-1');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $document = OwnDocument::query()->where('type', 'storno')->sole();
        $root = OwnDocument::query()->where('type', 'normal')->sole();
        $this->assertSame(2, $document->sequence_number);
        $this->assertSame($root->series_id, $document->series_id);
        $this->assertSame($root->id, $document->original_document_id);
        $this->assertSame(1, $document->modification_index);
        $this->assertSame([-15, -4, -19], [$document->net_total, $document->tax_total, $document->gross_total]);
        $this->assertSame(CanonicalJson::hash($document->payload), $document->payload_sha256);

        $payload = json_decode($document->payload, true);
        $this->assertSame('storno', $payload['type']);
        $this->assertSame('storno', $payload['correction']['kind']);
        $this->assertSame($root->document_number, $payload['correction']['original']['document_number']);
        $this->assertNull($payload['correction']['previous']);
        $this->assertSame([-5, -5, -5], array_column($payload['lines'], 'net'));
    }

    public function test_a_second_storno_for_the_same_original_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-2');
        $this->storno($tenantId, $original, 'storno-a');

        $this->assertRejected('already_cancelled', fn () => $this->storno($tenantId, $original, 'storno-b'));
        $this->assertSame(1, OwnDocument::query()->where('type', 'storno')->count());
        $this->assertSame(3, $this->openSeriesRow()->next_sequence);
    }

    public function test_a_cancelled_invoice_cannot_be_modified_and_a_storno_cannot_be_cancelled(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-3');
        $this->storno($tenantId, $original, 'storno-c');

        $this->assertRejected('original_cancelled', fn () => $this->modification($tenantId, $original, 'mod-after-storno'));

        $stornoInvoiceId = (int) OwnDocument::query()->where('type', 'storno')->value('invoice_id');
        $stornoData = $this->invoiceData(id: $stornoInvoiceId, tenantId: $tenantId, status: InvoiceStatus::Issued, type: InvoiceType::Storno, originalInvoiceId: $original->id);
        $this->assertRejected('already_cancelled', fn () => $this->storno($tenantId, $stornoData, 'storno-of-storno'));
        $this->assertSame(2, OwnDocument::query()->count());
    }

    public function test_the_second_modification_references_the_original_with_index_two(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-4');

        $this->modification($tenantId, $original, 'mod-1');
        $first = OwnDocument::query()->where('type', 'modification')->sole();
        $firstData = $this->invoiceData(id: $first->invoice_id, tenantId: $tenantId, status: InvoiceStatus::Issued, type: InvoiceType::Modification, originalInvoiceId: $original->id);

        $this->modification($tenantId, $firstData, 'mod-2', quantity: '3', net: 15, vat: 4, gross: 19, totals: [25, 7, 32]);

        $second = OwnDocument::query()->where('type', 'modification')->where('modification_index', 2)->sole();
        $root = OwnDocument::query()->where('type', 'normal')->sole();
        $this->assertSame($root->id, $first->original_document_id);
        $this->assertSame($root->id, $second->original_document_id);
        $this->assertSame(1, $first->modification_index);
        $payload = json_decode($second->payload, true);
        $this->assertSame($first->document_number, $payload['correction']['previous']['document_number']);
        $this->assertSame($root->document_number, $payload['correction']['original']['document_number']);
    }

    public function test_a_modification_must_build_on_the_latest_document_of_the_chain(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-5');
        $this->modification($tenantId, $original, 'mod-first');

        $this->assertRejected('original_not_latest', fn () => $this->modification($tenantId, $original, 'mod-stale'));
        $this->assertRejected('original_not_latest', fn () => $this->storno($tenantId, $original, 'storno-stale'));
        $this->assertSame(2, OwnDocument::query()->count());
    }

    public function test_a_modification_records_the_difference_and_the_total_delta(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-6');

        $this->modification($tenantId, $original, 'mod-diff');

        $payload = json_decode(OwnDocument::query()->where('type', 'modification')->sole()->payload, true);
        $changes = $payload['correction']['changes'];
        $this->assertSame([], $changes['header']);
        $this->assertCount(1, $changes['lines']);
        $this->assertSame(2, $changes['lines'][0]['index']);
        $this->assertSame('modified', $changes['lines'][0]['change']);
        $this->assertSame('1', $changes['lines'][0]['before']['quantity']);
        $this->assertSame('2', $changes['lines'][0]['after']['quantity']);
        $this->assertSame(['gross' => 7, 'net' => 5, 'tax' => 2], $changes['totals']);
    }

    public function test_a_modification_without_any_change_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-7');

        $this->assertRejected('modification_without_change', fn () => $this->modification($tenantId, $original, 'mod-noop', quantity: '1', net: 5, vat: 1, gross: 6, totals: [15, 4, 19]));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_a_storno_that_is_not_the_exact_negative_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-8');
        $invoiceId = $this->insertInvoiceRow($tenantId, 'storno-bad');
        [$first, , $third] = $this->negatedLines();
        $lines = [$first, new InvoiceLineData(2, 'Line two', '1', 5, 2700, -4, -1, -5, 'db', 'HU_STANDARD', VatTreatment::Standard), $third];
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $lines, netTotal: -14, vatTotal: -4, grossTotal: -18, type: InvoiceType::Storno, originalInvoiceId: $original->id);

        $this->assertRejected('storno_not_exact_negative', fn () => $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-bad'));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_the_same_operation_key_returns_the_same_derived_document_without_a_new_number(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-9');
        $invoiceId = $this->insertInvoiceRow($tenantId, 'storno-same');
        $invoice = $this->stornoData($tenantId, $invoiceId, $original);

        $first = $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-same');
        $second = $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-same');
        $reconciled = $this->provider()->reconcileDerived($invoice, $original, $this->credentials(), 'storno-same');

        $this->assertSame($first->providerInvoiceId, $second->providerInvoiceId);
        $this->assertSame($first->invoiceNumber, $reconciled->invoiceNumber);
        $this->assertSame(2, OwnDocument::query()->count());
        $this->assertSame(3, $this->openSeriesRow()->next_sequence);
    }

    public function test_reconciling_a_derived_operation_that_never_created_a_document_is_rejected(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-10');
        $invoice = $this->stornoData($tenantId, $this->insertInvoiceRow($tenantId, 'storno-none'), $original);

        $this->assertRejected('document_not_found', fn () => $this->provider()->reconcileDerived($invoice, $original, $this->credentials(), 'storno-none'));
    }

    public function test_the_storno_is_stored_as_a_pdf_that_refers_to_the_original(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-11');
        $root = OwnDocument::query()->sole();

        $this->storno($tenantId, $original, 'storno-pdf');

        $document = OwnDocument::query()->where('type', 'storno')->sole();
        $bytes = $this->provider()->fetchPdf((string) $document->id, $this->credentials());
        $this->assertNotNull($bytes);
        $text = PdfText::extract($bytes);
        $this->assertStringContainsString('Sztornó számla', $text);
        $this->assertStringContainsString($document->document_number, $text);
        $this->assertStringContainsString($root->document_number, $text);
    }

    public function test_the_modification_pdf_lists_the_changes(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-12');
        $root = OwnDocument::query()->sole();

        $this->modification($tenantId, $original, 'mod-pdf');

        $document = OwnDocument::query()->where('type', 'modification')->sole();
        $text = PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, $this->credentials()));
        $this->assertStringContainsString('Módosító számla', $text);
        $this->assertStringContainsString($root->document_number, $text);
    }

    public function test_corrections_are_not_blocked_or_counted_by_the_monthly_quota(): void
    {
        [$tenantId] = $this->readyTenant();
        config(['invoicing-own.quota.hard_limit_multiple' => 1]);
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($tenantId, (string) config('invoicing-own.quota.monthly_limit_key'), 1);
        $original = $this->issueOriginal($tenantId, 'orig-13');

        $this->assertRejected('quota_exceeded', fn () => $this->issueOriginal($tenantId, 'orig-13b'));

        $this->storno($tenantId, $original, 'storno-quota');

        $this->assertSame(1, OwnDocument::query()->where('type', 'storno')->count());
        $this->assertSame(1, OwnDocument::query()->where('type', 'normal')->count());
    }

    public function test_a_tenant_cannot_correct_another_tenants_document(): void
    {
        [$tenantA] = $this->readyTenant();
        $original = $this->issueOriginal($tenantA, 'orig-14');
        [$tenantB] = $this->readyTenant();

        $invoiceId = $this->insertInvoiceRow($tenantB, 'storno-foreign');
        $invoice = $this->stornoData($tenantB, $invoiceId, $original);

        $this->assertRejected('own_issuance_not_ready', fn () => $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-foreign'));
        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_a_correction_needs_an_issued_own_original_and_the_matching_type(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-15');
        $invoiceId = $this->insertInvoiceRow($tenantId, 'storno-wrong');
        $invoice = $this->stornoData($tenantId, $invoiceId, $original);

        $this->assertRejected('invalid_invoice_state', fn () => $this->provider()->requestModification($invoice, $original, $this->credentials(), 'storno-wrong'));

        $draftOriginal = $this->invoiceData(id: $original->id, tenantId: $tenantId, status: InvoiceStatus::Draft);
        $this->assertRejected('invalid_invoice_state', fn () => $this->provider()->requestStorno($invoice, $draftOriginal, $this->credentials(), 'storno-wrong'));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_the_operations_follow_the_issuance_gate(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-16');
        $provider = $this->provider();
        $invoice = $this->stornoData($tenantId, $this->insertInvoiceRow($tenantId, 'storno-gate'), $original);

        foreach (InvoiceOperation::cases() as $operation) {
            $this->assertTrue($provider->supportsOperation($operation));
        }

        $this->assertTrue($provider->isLocallyReady($invoice, InvoiceOperation::Storno, $original, $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Modification, $original, $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Storno, null, $this->credentials()));

        config(['invoicing-own.issuance_enabled' => false]);
        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Storno));
        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Storno, $original, $this->credentials()));
        $this->assertRejected('own_issuance_not_ready', fn () => $provider->requestStorno($invoice, $original, $this->credentials(), 'storno-gate'));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_a_correction_needs_the_issue_permission_of_its_actor(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-18');
        $stranger = User::factory()->create();

        foreach ([$stranger->id, 2_000_000_000] as $actorId) {
            $invoice = $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'storno-actor-'.$actorId), tenantId: $tenantId, lines: $this->negatedLines(), netTotal: -15, vatTotal: -4, grossTotal: -19, type: InvoiceType::Storno, originalInvoiceId: $original->id, actorId: $actorId);

            $this->assertRejected('not_authorized', fn () => $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-actor-'.$actorId));
        }

        $normal = $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'issue-actor'), tenantId: $tenantId, actorId: $stranger->id);
        $this->assertRejected('not_authorized', fn () => $this->provider()->issue($normal, $this->credentials(), 'issue-actor'));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_a_correction_needs_the_invoicing_package_of_the_tenant(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-19');
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);

        $this->assertRejected('package_not_entitled', fn () => $this->storno($tenantId, $original, 'storno-no-package'));
        $this->assertRejected('package_not_entitled', fn () => $this->modification($tenantId, $original, 'mod-no-package'));
        $this->assertRejected('package_not_entitled', fn () => $this->issueOriginal($tenantId, 'orig-19b'));
        $this->assertSame(1, OwnDocument::query()->count());

        $entitlements->resetModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $this->storno($tenantId, $original, 'storno-package-back');
        $this->assertSame(1, OwnDocument::query()->where('type', 'storno')->count());
    }

    public function test_a_tenant_without_a_plan_is_not_entitled(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->assertFalse($this->app->make(OwnIssuanceGate::class)->packageEntitled());
    }

    public function test_the_correction_keeps_the_currency_and_inherits_the_profile_of_the_original(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-20');
        $invoice = $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'storno-eur'), tenantId: $tenantId, lines: $this->negatedLines(), netTotal: -15, vatTotal: -4, grossTotal: -19, type: InvoiceType::Storno, originalInvoiceId: $original->id, currencyCode: 'EUR');

        $this->assertRejected('currency_mismatch', fn () => $this->provider()->requestStorno($invoice, $original, $this->credentials(), 'storno-eur'));
        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_the_derived_document_records_the_profile_and_currency_of_the_original(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-21');

        $this->modification($tenantId, $original, 'mod-inherit');

        $root = OwnDocument::query()->where('type', 'normal')->sole();
        $derived = OwnDocument::query()->where('type', 'modification')->sole();
        $this->assertSame([$root->profile_country_code, $root->profile_version, $root->currency_code], [$derived->profile_country_code, $derived->profile_version, $derived->currency_code]);
        $this->assertSame(json_decode($root->payload, true)['seller'], json_decode($derived->payload, true)['seller']);
    }

    public function test_the_chain_is_checked_again_inside_the_writer_after_the_locks_are_taken(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-22');
        $this->storno($tenantId, $original, 'storno-won');
        $root = OwnDocument::query()->where('type', 'normal')->sole();
        $body = json_decode($root->payload, true);
        unset($body['document'], $body['correction']);
        $body['type'] = 'storno';

        foreach (['lines', 'vat_summary'] as $key) {
            foreach ($body[$key] as $index => $row) {
                foreach (['net', 'tax', 'gross'] as $field) {
                    $body[$key][$index][$field] = -$row[$field];
                }
            }
        }

        $body['totals'] = ['net' => -15, 'tax' => -4, 'gross' => -19];
        $input = new OwnDocumentInput(
            invoiceId: $this->insertInvoiceRow($tenantId, 'storno-late'),
            operationKey: 'storno-late',
            issueDate: CarbonImmutable::today('Europe/Budapest'),
            issuedAt: CarbonImmutable::now(),
            fulfillmentDate: null,
            dueDate: null,
            currencyCode: 'HUF',
            netTotal: -15,
            taxTotal: -4,
            grossTotal: -19,
            profileCountryCode: 'HU',
            profileVersion: '1.0.0',
            numbering: new NumberingRules(true, '/^[A-Z0-9-]+$/', 50, true),
            templateVersion: '1.0.0',
            renderer: 'dompdf',
            rendererVersion: '3.1.6',
            appearance: 'electronic',
            body: $body,
            correction: new OwnCorrectionRequest(InvoiceType::Storno, $original->id),
        );

        try {
            $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Storno, fn () => $this->app->make(OwnDocumentWriter::class)->write($input));
            $this->fail('The second storno must be refused inside the writer.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('already_cancelled', $refused->reason);
        }

        $this->assertSame(1, OwnDocument::query()->where('type', 'storno')->count());
        $this->assertSame(3, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_verify_command_accepts_a_valid_chain_and_flags_a_broken_one(): void
    {
        [$tenantId] = $this->readyTenant();
        $original = $this->issueOriginal($tenantId, 'orig-17');
        $this->modification($tenantId, $original, 'mod-verify');

        $this->assertSame(0, Artisan::call('ft:invoicing-own:verify', ['--skip-pdf' => true]));

        $root = OwnDocument::query()->where('type', 'normal')->sole();
        $payload = json_encode(['document' => ['number' => 'RAW-000003']], JSON_THROW_ON_ERROR);
        DB::table('invoicing_own_documents')->insert([
            'tenant_id' => $tenantId,
            'invoice_id' => $this->insertInvoiceRow($tenantId, 'raw-chain'),
            'series_id' => $root->series_id,
            'sequence_number' => 3,
            'document_number' => 'RAW-000003',
            'operation_key' => 'raw-chain',
            'type' => 'modification',
            'original_document_id' => $root->id,
            'modification_index' => 5,
            'profile_country_code' => 'HU',
            'profile_version' => '1.0.0',
            'issued_at' => now(),
            'invoice_date' => now()->toDateString(),
            'currency_code' => 'HUF',
            'net_total' => 15,
            'tax_total' => 4,
            'gross_total' => 19,
            'payload' => $payload,
            'payload_sha256' => hash('sha256', $payload),
            'created_at' => now(),
        ]);

        $this->assertSame(1, Artisan::call('ft:invoicing-own:verify', ['--skip-pdf' => true]));
        $this->assertStringContainsString('modification index', Artisan::output());
    }

    private function issueOriginal(int $tenantId, string $key): InvoiceData
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);
        $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), $key);

        return $this->invoiceData(id: $invoiceId, tenantId: $tenantId, status: InvoiceStatus::Issued);
    }

    private function storno(int $tenantId, InvoiceData $original, string $key): InvoiceProviderResult
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);

        return $this->provider()->requestStorno($this->stornoData($tenantId, $invoiceId, $original), $original, $this->credentials(), $key);
    }

    private function stornoData(int $tenantId, int $invoiceId, InvoiceData $original): InvoiceData
    {
        return $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $this->negatedLines(), netTotal: -15, vatTotal: -4, grossTotal: -19, type: InvoiceType::Storno, originalInvoiceId: $original->id);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $totals
     */
    private function modification(int $tenantId, InvoiceData $original, string $key, string $quantity = '2', int $net = 10, int $vat = 3, int $gross = 13, array $totals = [20, 6, 26]): InvoiceProviderResult
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);
        $lines = [
            new InvoiceLineData(1, 'Line one', '1', 5, 2700, 5, 2, 7, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(2, 'Line two', $quantity, 5, 2700, $net, $vat, $gross, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(3, 'Line three', '1', 5, 2700, 5, 1, 6, 'db', 'HU_STANDARD', VatTreatment::Standard),
        ];
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $lines, netTotal: $totals[0], vatTotal: $totals[1], grossTotal: $totals[2], type: InvoiceType::Modification, originalInvoiceId: $original->id);

        return $this->provider()->requestModification($invoice, $original, $this->credentials(), $key);
    }

    /**
     * @return list<InvoiceLineData>
     */
    private function negatedLines(): array
    {
        return [
            new InvoiceLineData(1, 'Line one', '1', 5, 2700, -5, -2, -7, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(2, 'Line two', '1', 5, 2700, -5, -1, -6, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(3, 'Line three', '1', 5, 2700, -5, -1, -6, 'db', 'HU_STANDARD', VatTreatment::Standard),
        ];
    }

    private function provider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('own', []);
    }

    private function assertRejected(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The operation must be rejected with '.$reason.'.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame($reason, $rejected->reason);
        }
    }
}
