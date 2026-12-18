<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\ReconcileInvoiceProviderOperation;
use FountainTrade\Invoicing\Invoices\RecordInvoiceProviderResult;
use FountainTrade\Invoicing\Invoices\RevertRejectedInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

final class InvoiceProviderRejectionTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const SECRET = 'fake-api-secret-1234';

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private array $failureLogs = [];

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
        FakeInvoiceProvider::$issuanceBlocked = false;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$whileIssuing = null;
        FakeInvoiceProvider::$reconcileFailure = null;
        FakeInvoiceProvider::$stornoFailure = null;
        FakeInvoiceProvider::$derivedResult = null;
        FakeInvoiceProvider::$derivedCalls = 0;
        FakeInvoiceProvider::$derivedFailure = null;
        FakeInvoiceProvider::$issueCalls = 0;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
        Queue::fake();
    }

    public function test_a_provider_that_blocks_issuing_gives_a_422_with_the_blocking_message_and_leaves_the_draft_untouched(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        FakeInvoiceProvider::$issuanceBlocked = true;

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice'])
            ->assertJsonPath('errors.invoice.0', __('invoicing::invoicing.errors.issuance_blocked'));

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->operation_key);
        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
    }

    public function test_a_definitive_provider_rejection_returns_the_invoice_to_a_reissuable_draft_and_logs_a_reference(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->captureFailureLogs();
        FakeInvoiceProvider::$issueFailure = InvoiceProviderRejected::because('provider_http_error', 422, ['field_a']);
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));

        $response = $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice']);

        preg_match('/[0-9a-z]{26}/', (string) $response->json('errors.invoice.0'), $matches);
        $this->assertCount(1, $matches);
        $this->assertNotEmpty($matches, 'The user-facing message carries the error reference.');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->operation_key);
        $this->assertNull($invoice->issue_attempted_at);
        $this->assertNull($invoice->provider_code);
        $this->assertNull($invoice->seller_snapshot);
        $this->assertNull($invoice->invoice_number);

        $this->assertCount(1, $this->failureLogs);
        [$level, $message, $context] = $this->failureLogs[0];
        $this->assertSame('warning', $level);
        $this->assertSame('invoicing.provider_operation_failed', $message);
        $this->assertSame($matches[0] ?? null, $context['error_reference']);
        $this->assertSame($invoice->id, $context['invoice_id']);
        $this->assertSame('reverted_to_draft', $context['outcome']);
        $this->assertSame('provider_http_error', $context['reason']);
        $this->assertSame(422, $context['http_status']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($context, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($operationKey, json_encode($context, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Kiss Anna', json_encode($context, JSON_THROW_ON_ERROR));

        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(
            InvoiceStatus::Issued,
            'provider-1',
            'FAKE-2026-001',
            invoiceDate: CarbonImmutable::parse('2026-12-02'),
        );

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'issued');
        $this->assertSame(2, FakeInvoiceProvider::$issueCalls);
    }

    public function test_an_undecided_provider_failure_keeps_the_invoice_uncertain_but_is_logged(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->captureFailureLogs();
        FakeInvoiceProvider::$issueFailure = new \RuntimeException('Customer Kiss Anna api_key='.self::SECRET);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Uncertain, $invoice->status);
        $this->assertNotNull($invoice->operation_key);

        $this->assertCount(1, $this->failureLogs);
        [$level, , $context] = $this->failureLogs[0];
        $this->assertSame('error', $level);
        $this->assertSame('left_uncertain', $context['outcome']);
        $this->assertSame(\RuntimeException::class, $context['failure']);
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $context['error_reference']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($context, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Kiss Anna', json_encode($context, JSON_THROW_ON_ERROR));
    }

    public function test_a_missing_provider_document_reverts_the_uncertain_invoice_only_after_the_grace_period(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertJsonPath('invoice.status', 'uncertain');
        FakeInvoiceProvider::$reconcileFailure = InvoiceProviderRejected::because('document_not_found', 404);

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');
        $this->assertSame($operationKey, $invoice->fresh()->operation_key);

        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'draft');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->operation_key);
        $this->assertNull($invoice->provider_code);
    }

    public function test_the_reconciliation_hands_back_the_error_reference_of_the_revert_for_the_toast(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))]);
        FakeInvoiceProvider::$reconcileFailure = InvoiceProviderRejected::because('document_not_found', 404);
        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();

        [$reconciled, $reference] = $this->app->make(ReconcileInvoiceProviderOperation::class)->reconcileWithReference($invoice);

        $this->assertSame(InvoiceStatus::Draft, $reconciled->status);
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', (string) $reference);
    }

    public function test_a_failed_reconciliation_that_is_not_a_rejection_leaves_the_invoice_uncertain(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))]);
        FakeInvoiceProvider::$reconcileFailure = new \RuntimeException('provider down');
        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();
        $this->captureFailureLogs();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');

        $this->assertCount(1, $this->failureLogs);
        $this->assertSame('error', $this->failureLogs[0][0]);
        $this->assertSame('left_uncertain', $this->failureLogs[0][2]['outcome']);
    }

    public function test_a_rejected_derived_document_keeps_the_provider_and_seller_of_its_original(): void
    {
        [$manager, $original] = $this->draftInvoice();
        $originalKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), ['operation_key' => $originalKey]);
        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $original->id,
            $originalKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-original-1', 'FAKE-2026-001'),
        );
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();
        $storno = Invoice::withoutTenantScope()->where('invoice_type', 'storno')->firstOrFail();
        FakeInvoiceProvider::$stornoFailure = InvoiceProviderRejected::because('provider_http_error', 422);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $storno->id]), ['operation_key' => 'invoice-storno-'.bin2hex(random_bytes(12))])
            ->assertUnprocessable();

        $storno->refresh();
        $this->assertSame(InvoiceStatus::Draft, $storno->status);
        $this->assertSame('fake', $storno->provider_code);
        $this->assertNotNull($storno->seller_snapshot);
        $this->assertNull($storno->operation_key);
        FakeInvoiceProvider::$stornoFailure = null;
    }

    public function test_a_derived_document_is_reconciled_through_its_original_not_the_vendor_reference(): void
    {
        [$manager, $original] = $this->draftInvoice();
        $originalKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), ['operation_key' => $originalKey]);
        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $original->id,
            $originalKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-original-1', 'FAKE-2026-001'),
        );
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();
        $storno = Invoice::withoutTenantScope()->where('invoice_type', 'storno')->firstOrFail();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $storno->id]), ['operation_key' => 'invoice-storno-'.bin2hex(random_bytes(12))])
            ->assertJsonPath('invoice.status', 'uncertain');
        FakeInvoiceProvider::$reconcileFailure = new \RuntimeException('the vendor reference path must not be used');
        FakeInvoiceProvider::$derivedResult = new InvoiceProviderResult(
            InvoiceStatus::Issued,
            'provider-storno-1',
            'FAKE-2026-002',
            invoiceDate: CarbonImmutable::parse('2026-12-03'),
        );

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $storno->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'issued')
            ->assertJsonPath('invoice.invoice_number', 'FAKE-2026-002');

        $this->assertSame(1, FakeInvoiceProvider::$derivedCalls);
    }

    public function test_a_failing_derived_lookup_is_logged_and_leaves_the_storno_uncertain(): void
    {
        [$manager, $original] = $this->draftInvoice();
        $originalKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), ['operation_key' => $originalKey]);
        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $original->id,
            $originalKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-original-1', 'FAKE-2026-001'),
        );
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();
        $storno = Invoice::withoutTenantScope()->where('invoice_type', 'storno')->firstOrFail();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $storno->id]), ['operation_key' => 'invoice-storno-'.bin2hex(random_bytes(12))]);
        FakeInvoiceProvider::$derivedFailure = new \RuntimeException('Customer Kiss Anna api_key='.self::SECRET);
        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();
        $this->captureFailureLogs();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $storno->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');

        $this->assertSame(InvoiceStatus::Uncertain, $storno->fresh()->status);
        $this->assertCount(1, $this->failureLogs);
        [$level, , $context] = $this->failureLogs[0];
        $this->assertSame('error', $level);
        $this->assertSame('storno', $context['operation']);
        $this->assertSame('left_uncertain', $context['outcome']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($context, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Kiss Anna', json_encode($context, JSON_THROW_ON_ERROR));
    }

    public function test_a_derived_document_rejection_after_the_grace_period_returns_the_storno_to_draft(): void
    {
        [$manager, $original] = $this->draftInvoice();
        $originalKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), ['operation_key' => $originalKey]);
        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $original->id,
            $originalKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-original-1', 'FAKE-2026-001'),
        );
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();
        $storno = Invoice::withoutTenantScope()->where('invoice_type', 'storno')->firstOrFail();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $storno->id]), ['operation_key' => 'invoice-storno-'.bin2hex(random_bytes(12))]);
        FakeInvoiceProvider::$derivedFailure = InvoiceProviderRejected::because('original_not_cancelled');
        $this->captureFailureLogs();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $storno->id]))
            ->assertJsonPath('invoice.status', 'uncertain');
        $this->assertSame('invoicing.provider_rejection_within_grace', $this->failureLogs[0][1]);
        $this->assertSame('storno', $this->failureLogs[0][2]['operation']);

        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $storno->id]))
            ->assertJsonPath('invoice.status', 'draft');
        $this->assertSame('fake', $storno->fresh()->provider_code);
    }

    public function test_a_user_of_another_tenant_cannot_reconcile_an_uncertain_invoice(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertJsonPath('invoice.status', 'uncertain');
        FakeInvoiceProvider::$reconcileFailure = InvoiceProviderRejected::because('document_not_found', 404);
        $this->travel(config('invoicing.rejection_grace_seconds') + 60)->seconds();
        [$otherTenantId, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($otherManager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertNotFound();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Uncertain, $invoice->status);
        $this->assertNotNull($invoice->operation_key);
    }

    public function test_reverting_is_refused_unless_the_invoice_is_still_the_same_uncertain_operation(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey]);
        $reverter = $this->app->make(RevertRejectedInvoice::class);

        $this->assertNull($reverter->revert($invoice->id, 'invoice-issue-another-operation-key'));
        $this->assertSame(InvoiceStatus::Uncertain, $invoice->fresh()->status);

        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['provider_invoice_id' => 'provider-9']);
        $this->assertNull($reverter->revert($invoice->id, $operationKey));
        $this->assertSame(InvoiceStatus::Uncertain, $invoice->fresh()->status);
    }

    public function test_a_rejection_inside_the_grace_period_is_logged_at_info_level_without_a_reference(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))]);
        FakeInvoiceProvider::$reconcileFailure = InvoiceProviderRejected::because('document_not_found', 404);
        $this->captureFailureLogs();

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertJsonPath('invoice.status', 'uncertain');

        $this->assertCount(1, $this->failureLogs);
        [$level, $message, $context] = $this->failureLogs[0];
        $this->assertSame('info', $level);
        $this->assertSame('invoicing.provider_rejection_within_grace', $message);
        $this->assertSame('document_not_found', $context['reason']);
        $this->assertSame(404, $context['http_status']);
        $this->assertArrayNotHasKey('error_reference', $context);
    }

    public function test_a_provider_confirmation_arriving_after_the_revert_is_logged_as_an_error_and_never_dropped_silently(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey]);
        $this->assertNotNull($this->app->make(RevertRejectedInvoice::class)->revert($invoice->id, $operationKey));
        $this->captureFailureLogs();

        $result = $this->app->make(RecordInvoiceProviderResult::class)->record(
            $invoice->id,
            $operationKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-late-1', 'FAKE-2026-077'),
        );

        $this->assertSame(InvoiceStatus::Draft, $result->status);
        $this->assertNull($invoice->fresh()->invoice_number);
        $this->assertCount(1, $this->failureLogs);
        [$level, $message, $context] = $this->failureLogs[0];
        $this->assertSame('error', $level);
        $this->assertSame('invoicing.provider_confirmation_ignored', $message);
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $context['error_reference']);
        $this->assertSame('provider-late-1', $context['provider_invoice_id']);
        $this->assertSame('FAKE-2026-077', $context['invoice_number']);
        $this->assertSame($invoice->id, $context['invoice_id']);
        $this->assertStringNotContainsString($operationKey, json_encode($context, JSON_THROW_ON_ERROR));
    }

    public function test_an_unconfirmed_result_after_the_revert_is_ignored_quietly(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey]);
        $this->app->make(RevertRejectedInvoice::class)->revert($invoice->id, $operationKey);
        $this->captureFailureLogs();

        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $invoice->id,
            $operationKey,
            new InvoiceProviderResult(InvoiceStatus::Uncertain, null, null),
        );

        $this->assertSame([], $this->failureLogs);
        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }

    public function test_the_revert_moves_a_past_invoice_date_to_today_so_the_reissue_is_not_blocked_by_an_expired_date(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey]);
        $this->assertSame('2026-12-02', $invoice->fresh()->invoice_date->toDateString());

        $this->app->make(RevertRejectedInvoice::class)->revert($invoice->id, $operationKey);

        $this->assertSame(Carbon::now('Europe/Budapest')->toDateString(), $invoice->fresh()->invoice_date->toDateString());
    }

    public function test_the_revert_keeps_a_future_invoice_date(): void
    {
        [$manager, $invoice] = $this->draftInvoice();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey]);
        $future = Carbon::now('Europe/Budapest')->addDays(3)->toDateString();
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['invoice_date' => $future]);

        $this->app->make(RevertRejectedInvoice::class)->revert($invoice->id, $operationKey);

        $this->assertSame($future, $invoice->fresh()->invoice_date->toDateString());
    }

    private function captureFailureLogs(): void
    {
        $this->failureLogs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            if (str_starts_with($event->message, 'invoicing.provider_')) {
                $this->failureLogs[] = [$event->level, $event->message, $event->context];
            }
        });
    }

    /** @return array{0: User, 1: Invoice} */
    private function draftInvoice(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => self::SECRET]);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
                'vat_rate_code' => 'standard',
            ]],
        ]));

        return [$manager, Invoice::withoutTenantScope()->latest('id')->firstOrFail()];
    }
}
