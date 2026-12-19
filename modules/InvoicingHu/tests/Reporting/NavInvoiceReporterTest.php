<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Reporting;

use App\Models\User;
use ArrayObject;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSentReason;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Models\NavTransaction;
use FountainTrade\InvoicingHu\Models\NavTransactionItem;
use FountainTrade\InvoicingHu\Providers\InvoicingHuServiceProvider;
use FountainTrade\InvoicingHu\Reporting\NavInvoiceReporter;
use FountainTrade\InvoicingHu\Reporting\NavOutcomeUncertain;
use FountainTrade\InvoicingHu\Reporting\NavReportingEnvironment;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class NavInvoiceReporterTest extends TestCase
{
    use BuildsHungarianDrafts;
    use PreparesNavKeys;
    use RefreshDatabase;
    use ValidatesNavXml;

    public function test_the_full_path_from_the_exchange_token_to_the_done_status_is_accepted_and_every_request_is_schema_valid(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);

        $receipt = $this->reporter()->submit($document);
        $outcome = $this->reporter()->check($receipt);

        $this->assertSame('TRX000001', $receipt->reference);
        $this->assertSame(TaxReportOutcomeKind::Accepted, $outcome->kind);
        $this->assertSame(['tokenExchange', 'manageInvoice', 'queryTransactionStatus'], array_column($fake->requests, 'operation'));

        foreach ($fake->requests as $request) {
            $this->assertValidNavXml($request['body']);
            $this->assertSame(FakeNavOnlineInvoice::TEST_HOST, $request['host']);
        }

        $transaction = NavTransaction::query()->sole();
        $this->assertSame(NavTransaction::DONE, $transaction->status);
        $this->assertSame('TRX000001', $transaction->transaction_id);
        $this->assertSame(1, $transaction->attempts);
        $item = NavTransactionItem::query()->sole();
        $this->assertSame('FT-2026/00001', $item->invoice_number);
        $this->assertSame('CREATE', $item->invoice_operation);
        $this->assertSame('DONE', $item->invoice_status);
        $this->assertSame('accepted', $item->result);
    }

    public function test_the_internal_xml_is_stored_under_the_tenant_prefix_and_the_envelope_is_not(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();

        $this->reporter()->submit($this->document($tenantId));

        $transaction = NavTransaction::query()->sole();
        $this->assertSame(sprintf('tenants/%d/invoicing-hu/nav/%s.xml', $tenantId, $transaction->request_id), $transaction->payload_path);
        $stored = (string) Storage::disk('s3')->get($transaction->payload_path);
        $this->assertSame($transaction->payload_sha256, hash('sha256', $stored));
        $this->assertStringContainsString('<invoiceNumber>FT-2026/00001</invoiceNumber>', $stored);
        $this->assertStringNotContainsString('passwordHash', $stored);
        $this->assertStringNotContainsString('requestSignature', $stored);
        $this->assertStringNotContainsString('techuser', $stored);
        $sentInvoice = array_values($fake->transactions)[0]['items'][0]['content'];
        $this->assertSame($stored, $sentInvoice);
    }

    public function test_done_with_a_warning_is_accepted_with_warnings_and_keeps_only_codes_and_pointers(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->statusScript[] = ['status' => 'DONE', 'messages' => [['level' => 'WARN', 'code' => 'INVOICE_LINE_WARNING', 'tag' => 'invoiceMain/invoice/invoiceLines/line', 'line' => 3]]];
        $receipt = $this->reporter()->submit($this->document($tenantId));

        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::AcceptedWithWarnings, $outcome->kind);
        $this->assertSame(['INVOICE_LINE_WARNING'], $outcome->messageCodes);
        $item = NavTransactionItem::query()->sole();
        $this->assertSame('accepted_with_warnings', $item->result);
        $this->assertSame([['level' => 'WARN', 'code' => 'INVOICE_LINE_WARNING', 'tag' => 'invoiceMain/invoice/invoiceLines/line', 'line' => 3]], $item->messages);
        $stored = (string) json_encode(DB::table('invoicinghu_nav_transaction_items')->get());
        $this->assertStringNotContainsString('Kiss', $stored);
        $this->assertStringNotContainsString('Titkos', $stored);
    }

    public function test_an_aborted_transaction_is_rejected_with_its_error_codes(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->statusScript[] = ['status' => 'ABORTED', 'messages' => [['level' => 'ERROR', 'code' => 'INVALID_VAT_AMOUNT', 'tag' => 'invoiceMain/invoice/invoiceSummary', 'line' => 9]]];
        $receipt = $this->reporter()->submit($this->document($tenantId));

        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::Rejected, $outcome->kind);
        $this->assertSame('INVALID_VAT_AMOUNT', $outcome->code);
        $this->assertSame(['INVALID_VAT_AMOUNT'], $outcome->messageCodes);
        $this->assertSame(NavTransaction::ABORTED, NavTransaction::query()->sole()->status);
        $this->assertSame('rejected', NavTransactionItem::query()->sole()->result);
    }

    public function test_a_transaction_that_is_still_in_progress_is_retried_later_and_stays_open(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->statusScript[] = ['status' => 'PROCESSING', 'messages' => []];
        $receipt = $this->reporter()->submit($this->document($tenantId));

        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::RetryLater, $outcome->kind);
        $this->assertSame('PROCESSING', $outcome->code);
        $this->assertSame(NavTransaction::SENT, NavTransaction::query()->sole()->status);
        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($receipt)->kind);
    }

    public function test_a_timeout_without_a_transaction_id_is_not_resent_for_five_minutes_and_then_found_by_the_internal_xml(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->loseResponseAfterProcessing = true;
        $document = $this->document($tenantId);

        try {
            $this->reporter()->submit($document);
            $this->fail('The lost answer must surface as an unknown outcome.');
        } catch (NavOutcomeUncertain) {
        }

        $transaction = NavTransaction::query()->sole();
        $this->assertSame(NavTransaction::UNKNOWN, $transaction->status);
        $this->assertNull($transaction->transaction_id);
        $requests = count($fake->requests);

        try {
            $this->reporter()->recover($document, CarbonImmutable::now());
            $this->fail('The recovery must wait.');
        } catch (TaxReportNotSent $notSent) {
            $this->assertSame('recovery_too_early', $notSent->reasonCode);
        }

        $this->assertCount($requests, $fake->requests);

        $this->travel(6)->minutes();
        $receipt = $this->reporter()->recover($document, CarbonImmutable::now()->subMinutes(6));

        $this->assertSame('TRX000001', $receipt?->reference);
        $this->assertSame(['tokenExchange', 'manageInvoice', 'queryTransactionList', 'queryTransactionStatus'], array_column($fake->requests, 'operation'));
        $this->assertCount(1, $fake->transactions);
        $this->assertSame(NavTransaction::SENT, $transaction->refresh()->status);
        $this->assertSame('TRX000001', $transaction->transaction_id);

        foreach ($fake->requests as $request) {
            $this->assertValidNavXml($request['body']);
        }

        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($receipt)->kind);
    }

    public function test_a_lost_transaction_is_matched_by_the_invoice_number_when_the_stored_bytes_differ(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->loseResponseAfterProcessing = true;
        $document = $this->document($tenantId);

        try {
            $this->reporter()->submit($document);
        } catch (NavOutcomeUncertain) {
        }

        $fake->transactions['TRX000001']['items'][0]['content'] .= "\n";
        $this->travel(6)->minutes();

        $receipt = $this->reporter()->recover($document, CarbonImmutable::now()->subMinutes(6));

        $this->assertSame('TRX000001', $receipt?->reference);
    }

    public function test_a_request_that_never_reached_nav_is_sent_again_only_after_the_lookup_found_nothing(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        $fake->unreachable = true;

        try {
            $this->reporter()->submit($document);
            $this->fail('A request without an answer is an unknown outcome.');
        } catch (TaxReportNotSent $notSent) {
            $this->assertSame('UNREACHABLE', $notSent->reasonCode);
        }

        $fake->unreachable = false;
        $this->assertSame(0, NavTransaction::query()->count());
        $fake->loseRequest = true;

        try {
            $this->reporter()->submit($document);
            $this->fail('A lost manageInvoice request is an unknown outcome.');
        } catch (NavOutcomeUncertain) {
        }

        $fake->loseRequest = false;
        $this->assertSame([], $fake->transactions);
        $this->travel(6)->minutes();

        $this->assertNull($this->reporter()->recover($document, CarbonImmutable::now()->subMinutes(6)));
        $this->assertSame(NavTransaction::FAILED, NavTransaction::query()->sole()->status);
        $this->assertSame('not_found_at_authority', NavTransaction::query()->sole()->last_error_code);

        $receipt = $this->reporter()->submit($document);

        $this->assertSame('TRX000001', $receipt->reference);
        $this->assertCount(1, $fake->transactions);
        $this->assertSame(2, NavTransaction::query()->count());
    }

    public function test_a_transaction_that_exists_but_cannot_be_matched_is_never_sent_again(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->loseResponseAfterProcessing = true;
        $document = $this->document($tenantId);

        try {
            $this->reporter()->submit($document);
        } catch (NavOutcomeUncertain) {
        }

        $fake->transactions['TRX000001']['insDate'] = now()->subDays(3)->getTimestamp();
        $this->travel(6)->minutes();

        try {
            $this->reporter()->recover($document, CarbonImmutable::now()->subMinutes(6));
            $this->fail('A report that exists at NAV must not be treated as missing.');
        } catch (NavOutcomeUncertain $uncertain) {
            $this->assertSame('invoice_exists_unmatched', $uncertain->reasonCode);
        }

        $this->assertCount(1, $fake->transactions);
        $this->assertSame(NavTransaction::UNKNOWN, NavTransaction::query()->sole()->status);
    }

    public function test_an_internal_server_error_on_the_submission_is_an_unknown_outcome_and_not_a_blind_retry(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->beforeResponse = function () use ($fake): void {
            if (($fake->requests[array_key_last($fake->requests)]['operation'] ?? '') === 'manageInvoice') {
                $fake->forcedError = 'OPERATION_FAILED';
                $fake->forcedStatus = 500;
            }
        };

        $this->expectException(NavOutcomeUncertain::class);

        try {
            $this->reporter()->submit($this->document($tenantId));
        } finally {
            $this->assertSame(NavTransaction::UNKNOWN, NavTransaction::query()->sole()->status);
        }
    }

    public function test_maintenance_mode_is_retried_later_opens_the_breaker_and_logs_the_outage_start_and_end(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $log = Log::spy();
        $fake->forcedError = 'MAINTENANCE_MODE';
        $fake->forcedStatus = 503;

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::RetryLater, 'MAINTENANCE_MODE');

        $log->shouldHaveReceived('error')->withArgs(static fn (string $message): bool => $message === 'invoicing_hu.nav.outage_started')->once();
        $requests = count($fake->requests);
        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::RetryLater, 'nav_outage');
        $this->assertCount($requests, $fake->requests);
        $this->assertSame(0, NavTransaction::query()->count());

        $fake->forcedError = null;
        $this->travel(31)->seconds();
        $receipt = $this->reporter()->submit($this->document($tenantId));

        $this->assertSame('TRX000001', $receipt->reference);
        $log->shouldHaveReceived('notice')->withArgs(static fn (string $message, array $context): bool => $message === 'invoicing_hu.nav.outage_ended' && ($context['duration_seconds'] ?? null) >= 30)->once();
    }

    public function test_repeated_server_errors_open_the_breaker_only_after_the_threshold(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $log = Log::spy();
        $fake->forcedError = 'SERVICE_UNAVAILABLE';
        $fake->forcedStatus = 503;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::RetryLater, 'SERVICE_UNAVAILABLE');
        }

        $this->assertFalse(Cache::has('invoicing-hu:nav:breaker:test:tenant:'.$tenantId.':open'));

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::RetryLater, 'SERVICE_UNAVAILABLE');

        $this->assertTrue(Cache::has('invoicing-hu:nav:breaker:test:tenant:'.$tenantId.':open'));
        $log->shouldHaveReceived('error')->withArgs(static fn (string $message): bool => $message === 'invoicing_hu.nav.outage_started')->once();
    }

    public function test_authentication_failures_halt_the_report(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->forcedError = 'INVALID_SECURITY_USER';
        $fake->forcedStatus = 401;

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::Halted, 'INVALID_SECURITY_USER');
        $this->assertSame(0, NavTransaction::query()->count());

        $fake->forcedError = null;
        $receipt = $this->reporter()->submit($this->document($tenantId));
        $fake->forcedError = 'INVALID_SECURITY_USER';

        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::Halted, $outcome->kind);
        $this->assertSame('INVALID_SECURITY_USER', $outcome->code);
    }

    public function test_missing_credentials_halt_without_any_request(): void
    {
        [$tenantId, $fake] = $this->reportingTenant(saveCredentials: false);

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::Halted, 'CREDENTIALS_MISSING');

        $this->assertSame([], $fake->requests);
    }

    public function test_a_rejected_submission_is_logged_as_critical_and_retried_later(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $log = Log::spy();
        $fake->beforeResponse = function () use ($fake): void {
            if (($fake->requests[array_key_last($fake->requests)]['operation'] ?? '') === 'manageInvoice') {
                $fake->forcedError = 'INVALID_REQUEST';
                $fake->forcedStatus = 400;
            }
        };

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::RetryLater, 'INVALID_REQUEST');

        $log->shouldHaveReceived('critical')->withArgs(static fn (string $message): bool => $message === 'invoicing_hu.nav.request_failed')->once();
        $this->assertSame(NavTransaction::FAILED, NavTransaction::query()->sole()->status);
        $this->assertSame([], $fake->transactions);
    }

    public function test_the_platform_limiter_counts_the_traffic_of_two_tenants_together(): void
    {
        $this->freezeTime();
        config(['invoicing-hu.nav.requests_per_second' => 1]);
        [$first, $fake] = $this->reportingTenant();
        $this->reporter()->submit($this->document($first));

        [$second] = $this->reportingTenant(fake: $fake);

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($second)), TaxReportNotSentReason::RetryLater, 'THROTTLED');
        $this->assertSame(['tokenExchange', 'manageInvoice'], array_column($fake->requests, 'operation'));

        $this->travel(2)->seconds();
        $this->assertSame('TRX000002', $this->reporter()->submit($this->document($second))->reference);
    }

    public function test_every_request_id_is_unique_and_matches_the_nav_pattern(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();

        for ($index = 1; $index <= 3; $index++) {
            $receipt = $this->reporter()->submit($this->document($tenantId, sprintf('FT-2026/%05d', $index)));
            $this->reporter()->check($receipt);
        }

        $ids = array_column($fake->requests, 'requestId');
        $this->assertCount(9, $ids);
        $this->assertCount(9, array_unique($ids));

        foreach ($ids as $id) {
            $this->assertMatchesRegularExpression('/^[+a-zA-Z0-9_]{1,30}$/D', $id);
        }

        $this->assertSame(3, NavTransaction::query()->whereIn('request_id', $ids)->count());
    }

    public function test_a_tenant_never_sees_the_transactions_of_another_tenant(): void
    {
        [$first, $fake] = $this->reportingTenant();
        $document = $this->document($first);
        $receipt = $this->reporter()->submit($document);
        [$second] = $this->reportingTenant(fake: $fake);
        $requests = count($fake->requests);

        $this->assertSame(0, NavTransaction::query()->count());
        $this->assertSame(0, NavTransactionItem::query()->count());
        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::RetryLater, $outcome->kind);
        $this->assertSame('transaction_missing', $outcome->code);
        $this->assertNull($this->reporter()->recover($this->document($second), CarbonImmutable::now()));
        $this->assertCount($requests, $fake->requests);

        try {
            $this->reporter()->submit($this->document($first));
            $this->fail('A document of another tenant must not be sent in this context.');
        } catch (TaxReportNotSent $notSent) {
            $this->assertSame('tenant_context_mismatch', $notSent->reasonCode);
        }

        $this->assertSame(1, DB::table('invoicinghu_nav_transactions')->where('tenant_id', $first)->count());
        $this->assertSame(0, DB::table('invoicinghu_nav_transactions')->where('tenant_id', $second)->count());
    }

    public function test_an_issued_document_is_still_sent_and_checked_with_the_flag_off(): void
    {
        [$tenantId, $fake] = $this->reportingTenant(flag: false);
        $document = $this->document($tenantId);

        $receipt = $this->reporter()->submit($document);

        $this->assertSame('TRX000001', $receipt->reference);
        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($receipt)->kind);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
        $this->assertSame(1, NavTransaction::query()->count());
    }

    public function test_the_production_host_needs_the_platform_switch_and_the_tenant_flag(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId));

        $this->assertSame(NavEnvironment::Test, $this->app->make(NavReportingEnvironment::class)->for($tenantId));

        config(['invoicing-hu.nav.production_enabled' => true]);

        $this->assertEquals(NavEnvironment::Test, $this->app->make(NavReportingEnvironment::class)->for($tenantId));

        DB::table('invoicinghu_nav_production_approvals')->insert(['tenant_id' => $tenantId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(NavEnvironment::Production, $this->app->make(NavReportingEnvironment::class)->for($tenantId));

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId)), TaxReportNotSentReason::Halted, 'CREDENTIALS_MISSING');
        $this->assertSame([], $fake->requests);
    }

    public function test_a_document_the_profile_cannot_express_is_rejected_and_an_unsupported_operation_waits(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId, overrides: ['currencyCode' => 'EUR'])), TaxReportNotSentReason::Rejected, 'xml_unbuildable');
        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($tenantId, overrides: ['type' => InvoiceType::Storno])), TaxReportNotSentReason::RetryLater, 'operation_not_supported');

        $this->assertSame([], $fake->requests);
        $this->assertSame(0, NavTransaction::query()->count());
    }

    public function test_the_electronic_invoice_hash_is_sent_for_electronic_invoices_only(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $sha3 = hash('sha3-512', 'pdf');

        $this->reporter()->submit($this->document($tenantId));
        $this->reporter()->submit($this->document($tenantId, 'FT-2026/00002', ['appearance' => InvoiceAppearance::Paper]));

        $bodies = array_values(array_filter($fake->requests, static fn (array $request): bool => $request['operation'] === 'manageInvoice'));
        $this->assertStringContainsString('<electronicInvoiceHash cryptoType="SHA3-512">'.strtoupper($sha3).'</electronicInvoiceHash>', $bodies[0]['body']);
        $this->assertStringNotContainsString('electronicInvoiceHash', $bodies[1]['body']);
        $this->assertValidNavXml($bodies[0]['body']);
        $this->assertValidNavXml($bodies[1]['body']);
    }

    public function test_an_electronic_invoice_without_the_pdf_hash_waits_and_nothing_is_sent(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        $withoutHash = new IssuedDocumentData($document->document, $document->documentNumber, $document->issuedAt, $document->profileVersion, $document->payloadSha256, null, null, null);

        $this->assertNotSent(fn () => $this->reporter()->submit($withoutHash), TaxReportNotSentReason::RetryLater, 'pdf_hash_missing');

        $this->assertSame([], $fake->requests);
    }

    public function test_no_secret_reaches_the_database_the_stored_xml_or_the_logs(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $log = Log::spy();

        $receipt = $this->reporter()->submit($this->document($tenantId));
        $this->reporter()->check($receipt);

        $dump = (string) json_encode([DB::table('invoicinghu_nav_transactions')->get(), DB::table('invoicinghu_nav_transaction_items')->get()]);
        $dump .= (string) Storage::disk('s3')->get(NavTransaction::query()->sole()->payload_path);

        foreach ([$this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key'], FakeNavOnlineInvoice::TOKEN, 'techuser'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }

        $log->shouldNotHaveReceived('critical');
    }

    public function test_the_wired_profile_returns_the_nav_reporter(): void
    {
        $profile = $this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING);

        $this->assertInstanceOf(NavInvoiceReporter::class, $profile->reporter());
    }

    public function test_an_issued_document_is_still_sent_and_checked_without_the_package(): void
    {
        [$tenantId, $fake] = $this->reportingTenant(entitled: false);
        $document = $this->document($tenantId);

        $receipt = $this->reporter()->submit($document);

        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($receipt)->kind);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
    }

    public function test_the_reporting_is_a_system_action_that_does_not_depend_on_the_permission_of_the_caller(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        $receipt = $this->reporter()->submit($document);

        $this->actingAs(User::factory()->create());

        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($receipt)->kind);
        $this->assertSame('TRX000002', $this->reporter()->submit($this->document($tenantId, 'FT-2026/00002'))->reference);
        $this->assertSame(2, $this->manageInvoiceRequests($fake));
    }

    public function test_a_superseded_rejection_lets_the_document_be_submitted_again_under_a_new_request(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        $this->reporter()->submit($document);
        $transaction = NavTransaction::query()->sole();
        $transaction->forceFill(['status' => NavTransaction::ABORTED, 'transaction_id' => 'TRX000001'])->save();

        $this->assertNotSent(fn () => $this->reporter()->submit($document), TaxReportNotSentReason::Rejected, 'already_rejected_by_authority');

        $this->reporter()->supersedeRejected($tenantId, $document->documentNumber);
        $receipt = $this->reporter()->submit($document);

        $this->assertSame(NavTransaction::SUPERSEDED, $transaction->refresh()->status);
        $this->assertSame(2, NavTransaction::query()->count());
        $this->assertSame(2, $this->manageInvoiceRequests($fake));
        $this->assertNotSame('TRX000001', $receipt->reference);
        $this->assertNotSame($transaction->request_id, NavTransaction::query()->latest('id')->firstOrFail()->request_id);
    }

    public function test_the_same_transaction_id_at_another_tenant_does_not_hide_a_candidate_of_this_tenant(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->loseResponseAfterProcessing = true;
        $document = $this->document($tenantId);

        try {
            $this->reporter()->submit($document);
        } catch (NavOutcomeUncertain) {
        }

        [$other] = $this->reportingTenant(fake: $fake);
        DB::table('invoicinghu_nav_transactions')->insert([
            'tenant_id' => $other,
            'environment' => 'test',
            'operation' => 'manageInvoice',
            'request_id' => 'VNDOTHERTENANT0000000001',
            'transaction_id' => 'TRX000001',
            'status' => NavTransaction::SENT,
            'payload_sha256' => hash('sha256', 'other'),
            'payload_path' => 'tenants/'.$other.'/other.xml',
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);
        $this->travel(6)->minutes();

        $receipt = $this->reporter()->recover($document, CarbonImmutable::now()->subMinutes(6));

        $this->assertSame('TRX000001', $receipt?->reference);
        $this->assertSame(1, DB::table('invoicinghu_nav_transactions')->where('tenant_id', $other)->count());
    }

    public function test_server_errors_of_one_tenant_do_not_open_the_breaker_of_another_but_maintenance_mode_does(): void
    {
        [$first, $fake] = $this->reportingTenant();
        $fake->forcedError = 'SERVICE_UNAVAILABLE';
        $fake->forcedStatus = 503;

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertNotSent(fn () => $this->reporter()->submit($this->document($first)), TaxReportNotSentReason::RetryLater, 'SERVICE_UNAVAILABLE');
        }

        $requests = count($fake->requests);
        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($first)), TaxReportNotSentReason::RetryLater, 'nav_outage');
        $this->assertCount($requests, $fake->requests);

        $fake->forcedError = null;
        [$second] = $this->reportingTenant(fake: $fake);

        $this->assertSame('TRX000001', $this->reporter()->submit($this->document($second))->reference);

        $fake->forcedError = 'MAINTENANCE_MODE';
        $fake->forcedStatus = 503;
        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($second, 'FT-2026/00002')), TaxReportNotSentReason::RetryLater, 'MAINTENANCE_MODE');
        $fake->forcedError = null;
        [$third] = $this->reportingTenant(fake: $fake);
        $requests = count($fake->requests);

        $this->assertNotSent(fn () => $this->reporter()->submit($this->document($third)), TaxReportNotSentReason::RetryLater, 'nav_outage');
        $this->assertCount($requests, $fake->requests);
    }

    public function test_a_second_submission_of_the_same_document_never_sends_a_second_manage_invoice_request(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        /** @var ArrayObject<int, TaxReportNotSent> $inner */
        $inner = new ArrayObject;
        $nested = false;
        $fake->beforeResponse = function () use ($fake, $document, $inner, &$nested): void {
            if (! $nested && ($fake->requests[array_key_last($fake->requests)]['operation'] ?? '') === 'manageInvoice') {
                $nested = true;

                try {
                    $this->reporter()->submit($document);
                } catch (TaxReportNotSent $notSent) {
                    $inner->append($notSent);
                }
            }
        };

        $receipt = $this->reporter()->submit($document);

        $this->assertCount(1, $inner);
        $this->assertSame('submission_in_flight', $inner[0]->reasonCode);
        $this->assertSame('TRX000001', $receipt->reference);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
        $this->assertSame(1, NavTransaction::query()->count());
        $this->assertCount(1, Storage::disk('s3')->allFiles());

        $again = $this->reporter()->submit($document);

        $this->assertSame('TRX000001', $again->reference);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
        $this->assertCount(1, $fake->transactions);
        $this->assertCount(1, Storage::disk('s3')->allFiles());
    }

    public function test_an_unresolved_old_attempt_and_an_aborted_document_are_not_sent_again(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = $this->document($tenantId);
        $this->reporter()->submit($document);
        $transaction = NavTransaction::query()->sole();
        $transaction->forceFill(['status' => NavTransaction::PREPARED, 'transaction_id' => null, 'created_at' => now()->subMinutes(6)])->save();

        try {
            $this->reporter()->submit($document);
            $this->fail('An unresolved old attempt must be recovered, not repeated.');
        } catch (NavOutcomeUncertain $uncertain) {
            $this->assertSame('previous_attempt_unresolved', $uncertain->reasonCode);
        }

        $transaction->forceFill(['status' => NavTransaction::ABORTED, 'transaction_id' => 'TRX000001'])->save();

        $this->assertNotSent(fn () => $this->reporter()->submit($document), TaxReportNotSentReason::Rejected, 'already_rejected_by_authority');
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
    }

    private function manageInvoiceRequests(FakeNavOnlineInvoice $fake): int
    {
        return count(array_filter($fake->requests, static fn (array $request): bool => $request['operation'] === 'manageInvoice'));
    }

    /**
     * @return array{0: int, 1: FakeNavOnlineInvoice, 2: User}
     */
    private function reportingTenant(bool $flag = true, bool $saveCredentials = true, ?FakeNavOnlineInvoice $fake = null, bool $entitled = true): array
    {
        [$tenantId, $owner] = $this->navTenant(flag: $flag, entitled: $entitled);
        $fake ??= $this->fakeNav();
        Storage::fake('s3');

        if ($saveCredentials) {
            $this->app->make(NavTechnicalUserSettingsDirectory::class)->save($this->navValues(), NavEnvironment::Test);
        }

        return [$tenantId, $fake, $owner];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function document(int $tenantId, string $number = 'FT-2026/00001', array $overrides = []): IssuedDocumentData
    {
        return new IssuedDocumentData(
            $this->draft(['tenantId' => $tenantId, ...$overrides]),
            $number,
            CarbonImmutable::parse('2026-12-14'),
            '1.0.0',
            hash('sha256', 'payload'),
            null,
            hash('sha256', 'pdf'),
            hash('sha3-512', 'pdf'),
        );
    }

    private function reporter(): NavInvoiceReporter
    {
        $this->app->forgetInstance(NavInvoiceReporter::class);

        return $this->app->make(NavInvoiceReporter::class);
    }

    private function assertNotSent(callable $call, TaxReportNotSentReason $reason, string $code): void
    {
        try {
            $call();
        } catch (TaxReportNotSent $notSent) {
            $this->assertSame($reason, $notSent->reason);
            $this->assertSame($code, $notSent->reasonCode);

            return;
        }

        $this->fail('The report was expected to be certainly not sent.');
    }
}
