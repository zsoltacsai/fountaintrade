<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Console\MeasureNavCommand;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

final class MeasureNavCommandTest extends TestCase
{
    use PreparesNavKeys;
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
