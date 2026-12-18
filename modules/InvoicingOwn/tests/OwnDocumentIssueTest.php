<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\InvoicingOwn\Documents\CanonicalJson;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

final class OwnDocumentIssueTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_first_issue_creates_a_numbered_document_with_a_verifiable_digest(): void
    {
        [$tenantId] = $this->readyTenant();
        $year = CarbonImmutable::now('Europe/Budapest')->format('Y');

        $result = $this->issue($tenantId, 'key-1');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('FT-'.$year.'-000001', $result->invoiceNumber);
        $document = OwnDocument::query()->sole();
        $this->assertSame((string) $document->id, $result->providerInvoiceId);
        $this->assertSame(1, $document->sequence_number);
        $this->assertSame(CanonicalJson::hash($document->payload), $document->payload_sha256);
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
        $this->assertSame('FT-'.$year.'-000001', json_decode($document->payload, true)['document']['number']);
    }

    public function test_the_vat_summary_of_the_d27_case_is_15_net_4_vat_19_gross(): void
    {
        [$tenantId] = $this->readyTenant();

        $this->issue($tenantId, 'key-d27');

        $payload = json_decode(OwnDocument::query()->sole()->payload, true);
        $this->assertSame([['gross' => 19, 'net' => 15, 'tax' => 4, 'vat_rate_bp' => 2700, 'vat_rate_code' => 'HU_STANDARD']], $payload['vat_summary']);
        $this->assertSame(['gross' => 19, 'net' => 15, 'tax' => 4], $payload['totals']);
        $this->assertSame([2, 1, 1], array_column($payload['lines'], 'tax'));
    }

    public function test_numbers_are_sequential_without_gaps(): void
    {
        [$tenantId] = $this->readyTenant();

        foreach (range(1, 5) as $index) {
            $this->issue($tenantId, 'key-'.$index);
        }

        $this->assertSame([1, 2, 3, 4, 5], OwnDocument::query()->orderBy('sequence_number')->pluck('sequence_number')->all());
        $this->assertSame(6, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_same_operation_key_returns_the_same_document_without_a_new_number(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'same-key');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $first = $this->provider()->issue($invoice, $this->credentials(), 'same-key');
        $second = $this->provider()->issue($invoice, $this->credentials(), 'same-key');

        $this->assertSame($first->providerInvoiceId, $second->providerInvoiceId);
        $this->assertSame($first->invoiceNumber, $second->invoiceNumber);
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_same_operation_key_for_another_invoice_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'shared-key');
        $other = $this->insertInvoiceRow($tenantId, 'other-key');

        try {
            $this->provider()->issue($this->invoiceData(id: $other, tenantId: $tenantId), $this->credentials(), 'shared-key');
            $this->fail('A key bound to another invoice must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('operation_key_conflict', $rejected->reason);
        }

        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_an_error_inside_the_transaction_rolls_back_and_the_next_issue_reuses_the_number(): void
    {
        [$tenantId] = $this->readyTenant();
        Event::listen('eloquent.created: '.OwnDocument::class, static function (): never {
            throw new RuntimeException('Simulated failure after the insert.');
        });

        try {
            $this->issue($tenantId, 'failing-key');
            $this->fail('The simulated failure must surface.');
        } catch (RuntimeException) {
        }

        Event::forget('eloquent.created: '.OwnDocument::class);
        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame(1, $this->openSeriesRow()->next_sequence);

        $result = $this->issue($tenantId, 'next-key');

        $this->assertStringEndsWith('-000001', (string) $result->invoiceNumber);
        $this->assertSame(1, OwnDocument::query()->sole()->sequence_number);
    }

    public function test_a_clock_regression_is_refused_and_logged(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'key-1');
        OwnSeries::query()->update(['last_issued_date' => CarbonImmutable::now('Europe/Budapest')->addDay()->toDateString()]);

        $logged = [];
        Log::listen(static function (MessageLogged $event) use (&$logged): void {
            if ($event->message === 'invoicing-own.issue.sequence_guard') {
                $logged[] = $event->context;
            }
        });

        $this->assertRejected('issue_date_before_last_issued', fn () => $this->issue($tenantId, 'key-2'));

        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing-own.issue.refused', 'tenant_id' => $tenantId]);
        $this->assertSame([['tenant_id' => $tenantId, 'series_id' => $this->openSeriesRow()->id, 'reason' => 'issue_date_before_last_issued']], $logged);
    }

    public function test_the_invoice_date_must_be_today_in_the_tenant_time_zone(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'old-date');
        $yesterday = CarbonImmutable::today('Europe/Budapest')->subDay();

        $this->assertRejected('invoice_date_must_be_today', fn () => $this->provider()->issue(
            $this->invoiceData(id: $invoiceId, tenantId: $tenantId, invoiceDate: $yesterday),
            $this->credentials(),
            'old-date',
        ));
        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_inconsistent_amounts_are_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'bad-amounts');

        try {
            $this->provider()->issue(
                $this->invoiceData(id: $invoiceId, tenantId: $tenantId, netTotal: 16),
                $this->credentials(),
                'bad-amounts',
            );
            $this->fail('A header that differs from the lines must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('invalid_document', $rejected->reason);
            $this->assertContains('totals:sum_mismatch', $rejected->details);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_an_invoice_without_lines_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'no-lines');

        $this->assertRejected('invalid_document', fn () => $this->provider()->issue(
            $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: [], netTotal: 0),
            $this->credentials(),
            'no-lines',
        ));
    }

    public function test_the_quota_warns_above_the_limit_logs_it_and_blocks_above_three_times_the_limit(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->mock(Entitlements::class, static function ($mock): void {
            $mock->shouldReceive('limit')->with('own_invoices_per_month')->andReturn(1);
            $mock->shouldReceive('hasPlan')->andReturn(true);
            $mock->shouldReceive('hasModule')->with('invoicing')->andReturn(true);
        });

        $this->issue($tenantId, 'q-1');
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'invoicing-own.quota.over_limit']);

        $this->issue($tenantId, 'q-2');
        $this->issue($tenantId, 'q-3');
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing-own.quota.over_limit', 'tenant_id' => $tenantId]);

        $this->assertRejected('quota_exceeded', fn () => $this->issue($tenantId, 'q-4'));
        $this->assertSame(3, OwnDocument::query()->count());
    }

    public function test_reconcile_returns_the_document_or_a_rejection(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'rec-key');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $issued = $this->provider()->issue($invoice, $this->credentials(), 'rec-key');

        $reconciled = $this->provider()->reconcile($invoice, $this->credentials(), 'rec-key');
        $this->assertSame(InvoiceStatus::Issued, $reconciled->status);
        $this->assertSame($issued->invoiceNumber, $reconciled->invoiceNumber);

        $this->assertRejected('document_not_found', fn () => $this->provider()->reconcile($invoice, $this->credentials(), 'unknown-key'));
        $this->assertRejected('document_not_found', fn () => $this->provider()->reconcile($this->invoiceData(id: $invoiceId + 99, tenantId: $tenantId), $this->credentials(), 'rec-key'));
    }

    public function test_without_an_open_series_or_with_the_switch_off_the_provider_rejects(): void
    {
        [$tenantId] = $this->readyTenant(null);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'no-series');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $this->assertRejected('own_issuance_not_ready', fn () => $this->provider()->issue($invoice, $this->credentials(), 'no-series'));
        $this->assertFalse($this->provider()->supportsOperation(InvoiceOperation::Issue));
        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_an_exhausted_series_and_a_series_of_another_year_refuse_to_issue_and_are_logged(): void
    {
        [$tenantId] = $this->readyTenant();
        OwnSeries::query()->update(['next_sequence' => 1_000_000]);

        $this->assertRejected('series_exhausted', fn () => $this->issue($tenantId, 'ex-1'));

        OwnSeries::query()->update(['next_sequence' => 1, 'year' => ((int) CarbonImmutable::now('Europe/Budapest')->format('Y')) - 1]);
        $this->assertRejected('series_year_mismatch', fn () => $this->issue($tenantId, 'ex-2'));
        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'invoicing-own.issue.refused')->count());
    }

    public function test_a_provider_for_another_country_or_without_a_seller_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'de');

        $this->assertRejected('invalid_invoice_state', fn () => $this->provider()->issue($this->invoiceData('DE', $invoiceId, $tenantId), $this->credentials(), 'de'));
        $this->assertRejected('invalid_invoice_state', fn () => $this->provider()->issue($this->invoiceData(null, $invoiceId, $tenantId), $this->credentials(), 'de'));
    }

    public function test_another_tenant_never_sees_or_shares_the_documents_and_numbers(): void
    {
        [$tenantA] = $this->readyTenant();
        $this->issue($tenantA, 'shared-name');
        $this->issue($tenantA, 'second');

        [$tenantB] = $this->readyTenant();
        $this->assertNotSame($tenantA, $tenantB);
        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame(1, $this->openSeriesRow()->next_sequence);

        $result = $this->issue($tenantB, 'shared-name');

        $this->assertStringEndsWith('-000001', (string) $result->invoiceNumber);
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(3, OwnDocument::withoutTenantScope()->count());
        $this->actAsTenant($tenantA);
        $this->assertSame(2, OwnDocument::query()->count());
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

    private function issue(int $tenantId, string $key, ?InvoiceData $invoice = null): InvoiceProviderResult
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);

        return $this->provider()->issue($invoice ?? $this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), $key);
    }

    private function assertRejected(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The issue must be rejected with '.$reason.'.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame($reason, $rejected->reason);
        }
    }
}
