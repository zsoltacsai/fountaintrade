<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Invoices\InvoiceIssuanceStatus;
use FountainTrade\Billing\Invoices\PlatformInvoiceIssuer;
use FountainTrade\Billing\Invoices\PlatformInvoiceRecorder;
use FountainTrade\Billing\Jobs\RequestPlatformInvoice;
use FountainTrade\Billing\Lifecycle\BillingDataPurger;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Billing\Models\PlatformSetting;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Tests\Concerns\InteractsWithPayments;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\TestCase;

final class PlatformInvoicingTest extends TestCase
{
    use InteractsWithBilling;
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableCheckout();
        $this->seedPrices();
        $this->enableFeature('billing.platform-invoicing');
    }

    /**
     * @return array{0: int, 1: User, 2: ProviderSubscriptionState, 3: Subscription}
     */
    private function paidTenant(string $name = 'Billing Store', bool $livemode = false): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, $name);
        $this->actAsTenant($tenantId);
        $subscription = $this->createSubscription($tenantId, SubscriptionStatus::Active, BillingMode::Paid, 'start');
        $state = $this->fake()->createSubscription($subscription->public_id, 'start', CarbonImmutable::now()->addDays(20), $livemode, 3990, 'HUF', 'monthly');
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn () => ProviderSubscription::query()->create([
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_subscription_ref' => $state->ref,
            'livemode' => $livemode,
            'provider_status' => 'active',
            'current_period_end' => CarbonImmutable::now()->addDays(20),
        ]));

        return [$tenantId, $owner, $state, $subscription];
    }

    private function recorder(): PlatformInvoiceRecorder
    {
        return $this->app->make(PlatformInvoiceRecorder::class);
    }

    private function issuer(InvoiceIssuanceStatus|RuntimeException $result, ?string $invoicingId = null, ?string $pdf = null): RecordingInvoiceIssuer
    {
        $issuer = new RecordingInvoiceIssuer($result, $invoicingId, $pdf);
        $this->app->instance(PlatformInvoiceIssuer::class, $issuer);

        return $issuer;
    }

    private function liveInvoice(int $tenantId, Subscription $subscription, string $ref, string $status = Invoice::DRAFTED, ?string $invoicingId = 'inv-1', bool $livemode = true, ?CarbonImmutable $paidAt = null): Invoice
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenantId, static fn (): Invoice => Invoice::query()->create([
            'public_id' => strtolower((string) Str::ulid()),
            'subscription_id' => $subscription->id,
            'provider' => 'fake',
            'provider_invoice_id' => $ref,
            'livemode' => $livemode,
            'currency' => 'HUF',
            'net_minor' => 3990,
            'tax_minor' => 0,
            'gross_minor' => 3990,
            'tax_treatment' => 'aam',
            'tax_rate_basis_points' => 0,
            'customer_country' => 'HU',
            'status' => $status,
            'paid_at' => $paidAt ?? CarbonImmutable::now(),
            'invoicing_invoice_id' => $invoicingId,
            'invoice_request_key' => 'billing:fake:'.$ref.':subscription_invoice',
        ]));
    }

    public function test_a_paid_test_period_is_recorded_exactly_once_and_never_requested_from_the_issuer(): void
    {
        $issuer = $this->issuer(InvoiceIssuanceStatus::Drafted, 'inv-x');
        [$tenantId, , $state] = $this->paidTenant();
        $this->fake()->addPaidInvoice($state->ref, 'in_100', 3990);

        $this->postWebhook($this->webhookEvent('evt_inv_1', 'invoice_paid', $state->ref))->assertOk();
        $this->postWebhook($this->webhookEvent('evt_inv_2', 'invoice_paid', $state->ref))->assertOk();

        $invoice = Invoice::withoutTenantScope()->sole();
        $this->assertSame($tenantId, $invoice->tenant_id);
        $this->assertSame(Invoice::TEST, $invoice->status);
        $this->assertFalse($invoice->livemode);
        $this->assertSame('billing:fake:in_100:subscription_invoice', $invoice->invoice_request_key);
        $this->assertSame('aam', $invoice->tax_treatment);
        $this->assertSame([3990, 0, 3990], [$invoice->net_minor, $invoice->tax_minor, $invoice->gross_minor]);
        $this->assertFalse($invoice->amount_mismatch);
        $this->assertSame([], $issuer->requests);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.invoice.recorded')->count());
    }

    public function test_nothing_is_recorded_while_the_platform_invoicing_flag_is_off(): void
    {
        $this->disableFeature('billing.platform-invoicing');
        [, , $state] = $this->paidTenant();
        $this->fake()->addPaidInvoice($state->ref, 'in_off', 3990);

        $this->postWebhook($this->webhookEvent('evt_off', 'invoice_paid', $state->ref))->assertOk();

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_a_live_period_is_recorded_and_requested_through_the_queue_and_marked_for_manual_issuing(): void
    {
        Queue::fake();
        [$tenantId, , $state, $subscription] = $this->paidTenant('Live Store', true);
        $this->fake()->addPaidInvoice($state->ref, 'in_live', 3990, 'HUF', true);

        $recorded = $this->recorder()->recordPaid($subscription, $this->fake(), $state);

        $invoice = Invoice::withoutTenantScope()->sole();
        $this->assertSame(1, $recorded);
        $this->assertSame(Invoice::RECORDED, $invoice->status);
        Queue::assertPushed(RequestPlatformInvoice::class, fn (RequestPlatformInvoice $job): bool => $job->invoiceId === $invoice->id);
        $this->assertSame(0, $this->recorder()->recordPaid($subscription, $this->fake(), $state));
        $this->assertSame($tenantId, $invoice->tenant_id);

        (new RequestPlatformInvoice($invoice->id))->handle($this->app->make(PlatformInvoiceIssuer::class), new NullLogger);

        $invoice->refresh();
        $this->assertSame(Invoice::MANUAL, $invoice->status);
    }

    public function test_the_issuer_result_is_stored_and_a_failure_leaves_the_invoice_uncertain_without_a_new_request(): void
    {
        Queue::fake();
        $issuer = $this->issuer(InvoiceIssuanceStatus::Drafted, 'inv-77');
        [, , $state, $subscription] = $this->paidTenant('Live Store', true);
        $this->fake()->addPaidInvoice($state->ref, 'in_draft', 3990, 'HUF', true);
        $this->recorder()->recordPaid($subscription, $this->fake(), $state);
        $invoice = Invoice::withoutTenantScope()->sole();

        (new RequestPlatformInvoice($invoice->id))->handle($issuer, new NullLogger);
        (new RequestPlatformInvoice($invoice->id))->handle($issuer, new NullLogger);

        $invoice->refresh();
        $this->assertSame(Invoice::DRAFTED, $invoice->status);
        $this->assertSame('inv-77', $invoice->invoicing_invoice_id);
        $this->assertCount(1, $issuer->requests);
        $this->assertSame($invoice->invoice_request_key, $issuer->requests[0]->operationKey);

        $failing = $this->issuer(new RuntimeException('provider down'));
        $this->fake()->addPaidInvoice($state->ref, 'in_fail', 3990, 'HUF', true);
        $this->recorder()->recordPaid($subscription, $this->fake(), $state);
        $second = Invoice::withoutTenantScope()->where('provider_invoice_id', 'in_fail')->sole();

        (new RequestPlatformInvoice($second->id))->handle($failing, new NullLogger);
        (new RequestPlatformInvoice($second->id))->handle($failing, new NullLogger);

        $second->refresh();
        $this->assertSame(Invoice::UNCERTAIN, $second->status);
        $this->assertCount(1, $failing->requests);
    }

    public function test_a_charge_that_differs_from_the_subscription_price_is_flagged(): void
    {
        Queue::fake();
        [, , $state, $subscription] = $this->paidTenant('Live Store', true);
        $this->fake()->addPaidInvoice($state->ref, 'in_cycle', 5000, 'HUF', true, 'subscription_cycle');
        $this->fake()->addPaidInvoice($state->ref, 'in_prorated', 1234, 'HUF', true, 'subscription_update');
        $this->fake()->addPaidInvoice($state->ref, 'in_tax', 3990, 'HUF', true, 'subscription_cycle', 100);

        $this->recorder()->recordPaid($subscription, $this->fake(), $state);

        $flags = Invoice::withoutTenantScope()->orderBy('id')->pluck('amount_mismatch', 'provider_invoice_id')->all();
        $this->assertSame(['in_cycle' => true, 'in_prorated' => false, 'in_tax' => true], $flags);
    }

    public function test_the_tenant_sees_only_its_own_live_invoices_and_cannot_fetch_another_tenants_pdf(): void
    {
        $this->issuer(InvoiceIssuanceStatus::Drafted, 'inv-1', '%PDF-1.4 test');
        [$tenantA, $ownerA, , $subA] = $this->paidTenant('Store A');
        [$tenantB, $ownerB, , $subB] = $this->paidTenant('Store B');
        $own = $this->liveInvoice($tenantA, $subA, 'in_a');
        $this->liveInvoice($tenantA, $subA, 'in_a_test', livemode: false);
        $foreign = $this->liveInvoice($tenantB, $subB, 'in_b');
        $pending = $this->liveInvoice($tenantA, $subA, 'in_a_pending', Invoice::MANUAL, null);

        $this->actingAs($ownerA)->get('/app/billing/invoices')->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Invoices')
            ->has('invoices', 2)
            ->where('invoices.0.can_download', fn ($value): bool => in_array($value, [true, false], true)));

        $this->actingAs($ownerA)->get('/app/billing/invoices/'.$own->public_id.'/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($ownerA)->get('/app/billing/invoices/'.$foreign->public_id.'/pdf')->assertNotFound();
        $this->actingAs($ownerA)->get('/app/billing/invoices/'.$pending->public_id.'/pdf')->assertNotFound();
        $this->actingAs($ownerB)->get('/app/billing/invoices/'.$own->public_id.'/pdf')->assertNotFound();
        $this->assertSame($tenantB, $foreign->tenant_id);
    }

    public function test_the_pdf_is_not_available_with_the_manual_issuer(): void
    {
        [$tenantId, $owner, , $subscription] = $this->paidTenant();
        $invoice = $this->liveInvoice($tenantId, $subscription, 'in_manual');

        $this->actingAs($owner)->get('/app/billing/invoices/'.$invoice->public_id.'/pdf')->assertNotFound();
    }

    public function test_the_invoice_pages_are_closed_without_the_flag_and_without_the_view_permission(): void
    {
        [$tenantId, $owner, , $subscription] = $this->paidTenant();
        $invoice = $this->liveInvoice($tenantId, $subscription, 'in_perm');
        [, $cashier] = $this->tenantWithMember(SystemRole::Cashier, 'Cashier Store');

        $this->actingAs($cashier)->get('/app/billing/invoices')->assertForbidden();

        $this->disableFeature('billing.platform-invoicing');

        $this->actingAs($owner)->get('/app/billing/invoices')->assertNotFound();
        $this->actingAs($owner)->get('/app/billing/invoices/'.$invoice->public_id.'/pdf')->assertNotFound();
    }

    public function test_the_monthly_export_lists_the_live_invoices_of_the_month_and_neutralises_formulas(): void
    {
        [$tenantId, , , $subscription] = $this->paidTenant('=SUM(1+1)');
        $this->liveInvoice($tenantId, $subscription, 'in_may', paidAt: CarbonImmutable::parse('2027-05-10 12:00:00'));
        $this->liveInvoice($tenantId, $subscription, 'in_june', paidAt: CarbonImmutable::parse('2027-06-02 12:00:00'));
        $this->liveInvoice($tenantId, $subscription, 'in_may_test', livemode: false, paidAt: CarbonImmutable::parse('2027-05-11 12:00:00'));

        Artisan::call('ft:billing:invoices:export', ['month' => '2027-05']);
        $live = Artisan::output();
        Artisan::call('ft:billing:invoices:export', ['month' => '2027-05', '--test' => true]);
        $withTest = Artisan::output();

        $this->assertStringContainsString('in_may', $live);
        $this->assertStringNotContainsString('in_june', $live);
        $this->assertStringNotContainsString('in_may_test', $live);
        $this->assertStringContainsString('in_may_test', $withTest);
        $this->assertStringContainsString("'=SUM(1+1)", $live);
        $this->assertSame(2, count(array_filter(explode("\n", trim($live)))));
        $this->assertSame(2, Artisan::call('ft:billing:invoices:export', ['month' => 'nope']));
    }

    public function test_the_platform_admin_downloads_the_export_and_others_cannot(): void
    {
        [$tenantId, $owner, , $subscription] = $this->paidTenant();
        $this->liveInvoice($tenantId, $subscription, 'in_admin', paidAt: CarbonImmutable::parse('2027-05-10 12:00:00'));
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->get('/admin/billing/invoices/export?month=2027-05');

        $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('in_admin', (string) $response->getContent());
        $this->actingAs($admin)->get('/admin/billing/invoices/export?month=bad')->assertSessionHasErrors('month');
        $this->actingAs($owner)->get('/admin/billing/invoices/export?month=2027-05')->assertForbidden();
    }

    public function test_the_purger_keeps_the_accounting_rows_when_invoices_exist(): void
    {
        [$withInvoices, , , $subscription] = $this->paidTenant('Invoiced Store');
        $this->liveInvoice($withInvoices, $subscription, 'in_keep');
        [$plain] = $this->tenantWithMember(SystemRole::Owner, 'Plain Store');
        $this->createSubscription($plain, SubscriptionStatus::Active, BillingMode::Paid, 'start');

        $this->app->make(BillingDataPurger::class)->purge($withInvoices);
        $this->app->make(BillingDataPurger::class)->purge($plain);

        $this->assertSame(1, Invoice::withoutTenantScope()->where('tenant_id', $withInvoices)->count());
        $this->assertSame(1, Subscription::withoutTenantScope()->where('tenant_id', $withInvoices)->count());
        $this->assertSame(0, Subscription::withoutTenantScope()->where('tenant_id', $plain)->count());
    }

    public function test_the_paid_countries_platform_setting_overrides_the_config(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'PL']);
        $this->actAsTenant($tenantId);
        $payload = ['plan' => 'start', 'cycle' => 'monthly'];

        $this->actingAs($owner)->post('/app/billing/checkout', $payload)->assertSessionHasErrors('checkout');

        PlatformSetting::query()->create(['key' => 'paid_countries', 'value' => ['HU', 'PL']]);

        $this->actingAs($owner)->post('/app/billing/checkout', $payload)->assertSessionDoesntHaveErrors('checkout');
    }
}
