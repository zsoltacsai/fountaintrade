<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\ResolveUncertainInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Mockery;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class UncertainInvoiceResolutionTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData('HU', 'standard', 'ÁFA', 'VAT', 2700, VatTreatment::Standard, CarbonImmutable::parse('2026-01-01')));
        $this->app->instance(VatRateResolver::class, $rates);
        FakeInvoiceProvider::$ready = true;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$whileIssuing = null;
        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$reconcileResult = null;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    public function test_an_uncertain_result_keeps_its_error_code_in_the_log_the_invoice_and_the_response(): void
    {
        $log = Log::spy();
        [$tenantId, , $invoice, $response] = $this->uncertainInvoice('provider_totals_mismatch');

        $stored = $invoice->refresh();
        $this->assertSame(InvoiceStatus::Uncertain, $stored->status);
        $this->assertSame('provider_totals_mismatch', $stored->provider_message_code);
        $log->shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === 'invoicing.provider_result_uncertain'
            && $context['message_code'] === 'provider_totals_mismatch'
            && $context['invoice_id'] === $invoice->id
            && $context['tenant_id'] === $tenantId
            && isset($context['error_reference']))->once();

        $response->assertJsonPath('invoice.uncertain_reason', 'provider_totals_mismatch')
            ->assertJsonPath('invoice.uncertain_reason_label', __('invoicing::invoicing.uncertain_reasons.provider_totals_mismatch'));
    }

    public function test_an_unknown_error_code_is_shown_without_a_translation(): void
    {
        [, , , $response] = $this->uncertainInvoice('some_future_code');

        $response->assertJsonPath('invoice.uncertain_reason', 'some_future_code')
            ->assertJsonPath('invoice.uncertain_reason_label', __('invoicing::invoicing.uncertain_reasons.unknown', ['code' => 'some_future_code']));
    }

    public function test_the_operator_command_returns_an_uncertain_invoice_to_a_draft_with_an_audit_entry(): void
    {
        [$tenantId, , $invoice] = $this->uncertainInvoice('provider_items_mismatch');

        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops@example.com', '--reason' => 'Checked at the provider: no document exists', '--revert-to-draft' => true])
            ->assertSuccessful();

        $stored = Invoice::withoutTenantScope()->findOrFail($invoice->id);
        $this->assertSame(InvoiceStatus::Draft, $stored->status);
        $this->assertNull($stored->operation_key);
        $this->assertNull($stored->provider_message_code);
        $entry = DB::table('core_audit_logs')->where('action', 'invoicing.invoice.uncertain_reverted')->first();
        $this->assertNotNull($entry);
        $this->assertSame($tenantId, (int) $entry->tenant_id);
        $this->assertSame((string) $invoice->id, (string) $entry->subject_id);
        $this->assertStringContainsString('ops@example.com', (string) $entry->context);
    }

    public function test_the_operator_command_does_not_revert_an_invoice_the_provider_already_issued(): void
    {
        [$tenantId, , $invoice] = $this->uncertainInvoice('provider_items_mismatch');
        FakeInvoiceProvider::$reconcileResult = new InvoiceProviderResult(InvoiceStatus::Issued, 'P-9', 'FT-2026-9', issuedAt: CarbonImmutable::parse('2026-12-02 10:00:00'), invoiceDate: CarbonImmutable::parse('2026-12-02'));

        try {
            $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops@example.com', '--reason' => 'No document, I think', '--revert-to-draft' => true])
                ->assertFailed();
        } finally {
            FakeInvoiceProvider::$reconcileResult = null;
        }

        $stored = Invoice::withoutTenantScope()->findOrFail($invoice->id);
        $this->assertSame(InvoiceStatus::Issued, $stored->status);
        $this->assertSame('FT-2026-9', $stored->invoice_number);
        $this->assertSame(0, DB::table('core_audit_logs')->where('tenant_id', $tenantId)->where('action', 'invoicing.invoice.uncertain_reverted')->count());
    }

    public function test_the_operator_command_can_confirm_a_document_checked_by_hand(): void
    {
        Queue::fake();
        [, , $invoice] = $this->uncertainInvoice('provider_totals_mismatch');

        $this->command('ft:invoicing:resolve-uncertain', [
            'invoice' => $invoice->id,
            '--operator' => 'ops@example.com',
            '--reason' => 'Totals verified by hand',
            '--confirm-issued' => true,
            '--provider-invoice-id' => 'P-77',
            '--invoice-number' => 'FT-2026-77',
            '--invoice-date' => '2026-12-02',
        ])->assertSuccessful();

        $stored = Invoice::withoutTenantScope()->findOrFail($invoice->id);
        $this->assertSame(InvoiceStatus::Issued, $stored->status);
        $this->assertSame('FT-2026-77', $stored->invoice_number);
        $this->assertSame('P-77', $stored->provider_invoice_id);
        $this->assertNull($stored->provider_message_code);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.uncertain_confirmed')->count());
    }

    public function test_a_confirmation_is_not_audited_when_the_locked_invoice_did_not_become_issued(): void
    {
        [, , $invoice] = $this->uncertainInvoice('provider_totals_mismatch');
        $this->changeTheLockedInvoice(static function (Invoice $model): void {
            $model->operation_key = 'operation-key-changed-meanwhile';
        });

        try {
            $this->confirm($invoice);
            $this->fail('Expected the confirmation to be refused.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('not_uncertain', $exception->reason);
        }

        $stored = Invoice::withoutTenantScope()->findOrFail($invoice->id);
        $this->assertSame(InvoiceStatus::Uncertain, $stored->status);
        $this->assertNull($stored->invoice_number);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.uncertain_confirmed')->count());
    }

    public function test_a_confirmation_that_lost_the_race_to_the_same_issue_is_an_unaudited_success(): void
    {
        [, , $invoice] = $this->uncertainInvoice('provider_totals_mismatch');
        $this->changeTheLockedInvoice(static function (Invoice $model): void {
            $model->status = InvoiceStatus::Issued;
            $model->provider_invoice_id = 'P-77';
            $model->invoice_number = 'FT-2026-77';
        });

        $resolved = $this->confirm($invoice);

        $this->assertSame(InvoiceStatus::Issued, $resolved->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.uncertain_confirmed')->count());
    }

    public function test_a_confirmation_that_lost_the_race_to_a_different_issue_is_refused(): void
    {
        [, , $invoice] = $this->uncertainInvoice('provider_totals_mismatch');
        $this->changeTheLockedInvoice(static function (Invoice $model): void {
            $model->status = InvoiceStatus::Issued;
            $model->provider_invoice_id = 'P-88';
            $model->invoice_number = 'FT-2026-88';
        });

        $this->expectException(InvalidInvoice::class);

        try {
            $this->confirm($invoice);
        } finally {
            $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.uncertain_confirmed')->count());
        }
    }

    public function test_the_operator_command_refuses_to_run_without_an_operator_a_reason_or_exactly_one_action(): void
    {
        [, , $invoice] = $this->uncertainInvoice('provider_totals_mismatch');

        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--reason' => 'x', '--revert-to-draft' => true])->assertFailed();
        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops', '--revert-to-draft' => true])->assertFailed();
        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops', '--reason' => 'x'])->assertFailed();
        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops', '--reason' => 'x', '--revert-to-draft' => true, '--confirm-issued' => true])->assertFailed();

        $this->assertSame(InvoiceStatus::Uncertain, Invoice::withoutTenantScope()->findOrFail($invoice->id)->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'invoicing.invoice.uncertain_%')->count());
    }

    public function test_the_operator_command_does_not_touch_an_invoice_that_is_not_uncertain(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['invoice_date' => '2026-12-02', 'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->command('ft:invoicing:resolve-uncertain', ['invoice' => $invoice->id, '--operator' => 'ops', '--reason' => 'x', '--revert-to-draft' => true])->assertFailed();

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'invoicing.invoice.uncertain_%')->count());
    }

    /**
     * @return array{0: int, 1: User, 2: Invoice, 3: TestResponse<Response>}
     */
    private function uncertainInvoice(string $messageCode): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(InvoiceStatus::Uncertain, 'P-9', null, $messageCode);

        $response = $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertOk();

        return [$tenantId, $manager, $invoice, $response];
    }

    private function confirm(Invoice $invoice): Invoice
    {
        return $this->app->make(ResolveUncertainInvoice::class)->confirmIssued($invoice->id, 'P-77', 'FT-2026-77', CarbonImmutable::parse('2026-12-02'), 'ops@example.com', 'Totals verified by hand');
    }

    private function changeTheLockedInvoice(Closure $change): void
    {
        $retrievals = 0;
        Invoice::retrieved(function (Invoice $model) use (&$retrievals, $change): void {
            $retrievals++;

            if ($retrievals === 3) {
                $change($model);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
