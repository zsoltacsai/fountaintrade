<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Console\MeasureNavCommand;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateSettings;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use SimpleXMLElement;
use Tests\TestCase;

final class MeasureNavCommandTest extends TestCase
{
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_a_submission_whose_response_was_lost_is_matched_to_its_transaction_and_never_sent_twice(): void
    {
        [$tenantId, $fake] = $this->measuringTenant();
        $fake->loseResponseAfterProcessing = true;
        $fake->beforeResponse = function () use ($fake): void {
            if ($this->lastOperation($fake) === 'queryInvoiceCheck') {
                $fake->loseResponseAfterProcessing = false;
            }
        };

        $output = $this->measure($tenantId, 'run-lost-response');

        $this->assertStringContainsString('no response (timeout or connection loss)', $output);
        $this->assertStringContainsString('reconcile: matched transaction TRX000001', $output);
        $this->assertStringContainsString('status=DONE', $output);
        $this->assertCount(1, $fake->transactions);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
    }

    public function test_a_request_that_never_arrived_is_resent_with_the_same_request_id_and_invoice_number(): void
    {
        [$tenantId, $fake] = $this->measuringTenant();
        $fake->loseRequest = true;
        $fake->beforeResponse = function () use ($fake): void {
            if ($this->lastOperation($fake) === 'queryInvoiceCheck') {
                $fake->loseRequest = false;
            }
        };

        $output = $this->measure($tenantId, 'run-lost-request');

        $this->assertStringContainsString('reconcile: not found, resending with the same request id and invoice number', $output);
        $this->assertCount(1, $fake->transactions);

        $attempts = array_values(array_filter($fake->requests, static fn (array $request): bool => $request['operation'] === 'manageInvoice'));
        $this->assertCount(2, $attempts);
        $this->assertSame($attempts[0]['requestId'], $attempts[1]['requestId']);
        $this->assertSame($this->invoiceNumberOf($attempts[0]['body']), $this->invoiceNumberOf($attempts[1]['body']));
    }

    public function test_an_interrupted_run_resumes_from_the_journal_without_a_second_submission(): void
    {
        [$tenantId, $fake] = $this->measuringTenant();
        $fake->loseResponseAfterProcessing = true;
        $fake->beforeResponse = function () use ($fake): void {
            if ($this->lastOperation($fake) === 'queryInvoiceCheck') {
                $fake->unreachable = true;
            }
        };

        $first = $this->measure($tenantId, 'run-resumed');

        $this->assertStringContainsString('reconcile: the invoice exists but its transaction was not found', $first);
        $this->assertCount(1, $fake->transactions);

        $fake->unreachable = false;
        $fake->loseResponseAfterProcessing = false;
        $fake->beforeResponse = null;
        $second = $this->measure($tenantId, 'run-resumed');

        $this->assertStringContainsString('resume: the previous attempt may have reached the authority', $second);
        $this->assertStringContainsString('reconcile: matched transaction TRX000001', $second);
        $this->assertCount(1, $fake->transactions);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
    }

    public function test_a_finished_run_is_not_submitted_again(): void
    {
        [$tenantId, $fake] = $this->measuringTenant();

        $this->measure($tenantId, 'run-finished');
        $second = $this->measure($tenantId, 'run-finished');

        $this->assertStringContainsString('resume: transaction TRX000001 is already known', $second);
        $this->assertCount(1, $fake->transactions);
        $this->assertSame(1, $this->manageInvoiceRequests($fake));
    }

    public function test_the_run_id_is_validated(): void
    {
        [$tenantId] = $this->measuringTenant();

        $this->assertSame(2, Artisan::call(MeasureNavCommand::NAME, ['case' => 'base', '--tenant' => (string) $tenantId, '--run' => '../escape']));
    }

    public function test_the_foreign_case_submits_foreign_amounts_with_the_given_rate_and_forint_vat(): void
    {
        [$tenantId, $fake] = $this->measuringTenant();
        $this->enableFeature(ExchangeRateSettings::FLAG, FeatureScope::tenant($tenantId));
        $this->declareBasis($tenantId, 'mnb');

        Artisan::call(MeasureNavCommand::NAME, ['case' => 'foreign', '--tenant' => (string) $tenantId, '--run' => 'run-foreign', '--buyer-tax-number' => '98765434', '--currency' => 'EUR', '--rate' => '366.2', '--rate-source' => 'mnb']);
        $output = Artisan::output();

        $this->assertStringContainsString('status=DONE', $output);
        $xml = $this->submittedInvoice($fake);
        $this->assertSame('EUR', $this->valueOf($xml, 'currencyCode'));
        $this->assertSame('366.2', rtrim(rtrim($this->valueOf($xml, 'exchangeRate'), '0'), '.'));
        $this->assertNotSame('', $this->valueOf($xml, 'invoiceVatAmountHUF'));
    }

    public function test_the_foreign_case_needs_a_currency_and_a_rate(): void
    {
        [$tenantId] = $this->measuringTenant();

        $this->assertSame(2, Artisan::call(MeasureNavCommand::NAME, ['case' => 'foreign', '--tenant' => (string) $tenantId]));
        $this->assertSame(2, Artisan::call(MeasureNavCommand::NAME, ['case' => 'foreign', '--tenant' => (string) $tenantId, '--currency' => 'EUR']));
    }

    private function submittedInvoice(FakeNavOnlineInvoice $fake): ?SimpleXMLElement
    {
        foreach ($fake->requests as $request) {
            if ($request['operation'] !== 'manageInvoice') {
                continue;
            }

            $document = simplexml_load_string($request['body']);
            $encoded = $document === false ? [] : $document->xpath('//*[local-name()="invoiceData"]');
            $xml = base64_decode(is_array($encoded) && $encoded !== [] ? (string) $encoded[0] : '', true);
            $invoice = simplexml_load_string((string) $xml);

            return $invoice === false ? null : $invoice;
        }

        return null;
    }

    private function valueOf(?SimpleXMLElement $xml, string $name): string
    {
        $nodes = $xml?->xpath('//*[local-name()="'.$name.'"]');

        return is_array($nodes) && $nodes !== [] ? (string) $nodes[0] : '';
    }

    /**
     * @return array{0: int, 1: FakeNavOnlineInvoice}
     */
    private function measuringTenant(): array
    {
        Sleep::fake();
        Storage::fake('local');
        $this->navAccount['tax_number'] = '12345676';
        [$tenantId, $owner] = $this->navTenant();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update([
            'tax_number' => '12345676-2-42',
            'headquarters_house_number' => '1',
            'headquarters_street_type' => 'utca',
        ]);
        $fake = $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        return [$tenantId, $fake];
    }

    private function measure(int $tenantId, string $run): string
    {
        Artisan::call(MeasureNavCommand::NAME, ['case' => 'base', '--tenant' => (string) $tenantId, '--run' => $run, '--buyer-tax-number' => '98765434']);

        return Artisan::output();
    }

    private function lastOperation(FakeNavOnlineInvoice $fake): string
    {
        $last = $fake->requests === [] ? null : $fake->requests[array_key_last($fake->requests)];

        return $last === null ? '' : $last['operation'];
    }

    private function manageInvoiceRequests(FakeNavOnlineInvoice $fake): int
    {
        return count(array_filter($fake->requests, static fn (array $request): bool => $request['operation'] === 'manageInvoice'));
    }

    private function invoiceNumberOf(string $body): string
    {
        $document = simplexml_load_string($body);
        $encoded = $document === false ? [] : $document->xpath('//*[local-name()="invoiceData"]');
        $xml = base64_decode(is_array($encoded) && $encoded !== [] ? (string) $encoded[0] : '', true);
        $invoice = simplexml_load_string((string) $xml);
        $numbers = $invoice === false ? [] : $invoice->xpath('//*[local-name()="invoiceNumber"]');

        return is_array($numbers) && $numbers !== [] ? (string) $numbers[0] : '';
    }
}
