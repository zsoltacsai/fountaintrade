<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentInput;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnLimitsTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_payload_of_exactly_the_maximum_size_is_accepted_and_one_byte_more_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $overhead = strlen($this->write($tenantId, 'pad-0', 0)->payload);
        $padding = OwnDocumentWriter::MAX_PAYLOAD_BYTES - $overhead;

        $accepted = $this->write($tenantId, 'pad-max', $padding);
        $this->assertSame(OwnDocumentWriter::MAX_PAYLOAD_BYTES, strlen($accepted->payload));

        try {
            $this->write($tenantId, 'pad-over', $padding + 1);
            $this->fail('A payload above the maximum must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('payload_too_large', $refused->reason);
        }

        $this->assertSame(2, OwnDocument::query()->count());
        $this->assertSame(3, $this->openSeriesRow()->next_sequence);
    }

    public function test_an_invoice_with_the_maximum_number_of_lines_is_issued_and_one_more_is_refused(): void
    {
        [$tenantId] = $this->readyTenant();
        $provider = $this->app->make(OwnInvoiceProvider::class);

        $maximum = IssueOwnDocument::MAX_LINES;
        $accepted = $this->insertInvoiceRow($tenantId, 'lines-max');
        $result = $provider->issue($this->invoiceWithLines($accepted, $tenantId, $maximum), new InvoiceProviderCredentials('own', []), 'lines-max');
        $this->assertNotNull($result->invoiceNumber);
        $this->assertCount($maximum, json_decode(OwnDocument::query()->sole()->payload, true)['lines']);

        $over = $this->insertInvoiceRow($tenantId, 'lines-over');

        try {
            $provider->issue($this->invoiceWithLines($over, $tenantId, $maximum + 1), new InvoiceProviderCredentials('own', []), 'lines-over');
            $this->fail('More lines than the maximum must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('invalid_document', $rejected->reason);
            $this->assertContains('lines:too_many', $rejected->details);
        }

        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_provider_stays_unavailable_until_the_download_hardening_gate_is_open(): void
    {
        $this->readyTenant();
        $provider = $this->app->make(OwnInvoiceProvider::class);

        $this->assertTrue($provider->isAvailableForCurrentTenant());

        config(['invoicing-own.pdf_download_hardened' => false]);

        $this->assertFalse($provider->isAvailableForCurrentTenant());
        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
    }

    public function test_a_replayed_operation_key_is_checked_against_the_invoice_tenant_and_the_line_limit(): void
    {
        [$tenantId] = $this->readyTenant();
        $provider = $this->app->make(OwnInvoiceProvider::class);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'replay-key');
        $first = $provider->issue($this->invoiceWithLines($invoiceId, $tenantId, 2), new InvoiceProviderCredentials('own', []), 'replay-key');

        $again = $provider->issue($this->invoiceWithLines($invoiceId, $tenantId, 2), new InvoiceProviderCredentials('own', []), 'replay-key');
        $this->assertSame($first->invoiceNumber, $again->invoiceNumber);

        try {
            $provider->issue($this->invoiceWithLines($invoiceId, $tenantId, IssueOwnDocument::MAX_LINES + 1), new InvoiceProviderCredentials('own', []), 'replay-key');
            $this->fail('A replay above the line limit must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('invalid_document', $rejected->reason);
            $this->assertContains('lines:too_many', $rejected->details);
        }

        $other = $this->insertInvoiceRow($tenantId, 'replay-other');

        try {
            $provider->issue($this->invoiceWithLines($other, $tenantId, 2), new InvoiceProviderCredentials('own', []), 'replay-key');
            $this->fail('A key of another invoice must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('operation_key_conflict', $rejected->reason);
        }

        $this->assertSame(1, OwnDocument::query()->count());
    }

    public function test_the_hundredth_series_can_be_opened_and_the_next_one_is_refused(): void
    {
        [$tenantId, $owner] = $this->readyTenant(null);
        $limit = OwnSeriesManager::MAX_SERIES_PER_TENANT;

        for ($index = 1; $index < $limit; $index++) {
            DB::table('invoicing_own_series')->insert([
                'tenant_id' => $tenantId,
                'prefix' => 'S'.$index,
                'pattern' => '{prefix}-{year}-{sequence}',
                'sequence_width' => 6,
                'year' => 2026,
                'next_sequence' => 1,
                'opened_at' => now(),
                'closed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $last = $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'LAST', 'year' => 2026])->assertCreated()->json('series.id');
        $this->assertSame($limit, OwnSeries::query()->count());

        $this->actingAs($owner)->postJson(route('invoicing.own.series.close', $last))->assertOk();
        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'OVER', 'year' => 2026])
            ->assertUnprocessable()->assertJsonValidationErrors('prefix');
        $this->assertSame($limit, OwnSeries::query()->count());
    }

    private function write(int $tenantId, string $key, int $padding): OwnDocument
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);

        return $this->app->make(OwnDocumentWriter::class)->write(new OwnDocumentInput(
            invoiceId: $invoiceId,
            operationKey: $key,
            issueDate: CarbonImmutable::today('Europe/Budapest'),
            issuedAt: CarbonImmutable::now(),
            fulfillmentDate: null,
            dueDate: null,
            currencyCode: 'HUF',
            netTotal: 15,
            taxTotal: 4,
            grossTotal: 19,
            profileCountryCode: 'HU',
            profileVersion: '1.0.0',
            numbering: new NumberingRules(true, '/^[A-Z0-9-]+$/', 50, true),
            templateVersion: '1.0.0',
            renderer: 'dompdf',
            rendererVersion: '3.1.6',
            appearance: 'electronic',
            body: ['pad' => str_repeat('a', $padding)],
        ));
    }

    private function invoiceWithLines(int $invoiceId, int $tenantId, int $count): InvoiceData
    {
        $lines = [];

        for ($index = 1; $index <= $count; $index++) {
            $lines[] = new InvoiceLineData($index, 'Line '.$index, '1', 1, 0, 1, 0, 1, 'db', 'HU_ZERO', VatTreatment::Standard);
        }

        return $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $lines, netTotal: $count, vatTotal: 0, grossTotal: $count);
    }
}
