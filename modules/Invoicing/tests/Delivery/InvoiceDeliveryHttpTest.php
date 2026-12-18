<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveries;
use FountainTrade\Invoicing\Http\Controllers\InvoiceDeliveryController;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class InvoiceDeliveryHttpTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_a_manager_queues_the_invoice_for_one_recipient(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();

        $response = $this->actingAs($manager)->postJson($this->storeUrl($invoice), [
            'recipients' => ['Buyer@Example.com'],
            'message' => "Köszönjük a vásárlást!\nÜdv.",
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('over_quota', false)
            ->assertJsonPath('deliveries.0.status', 'queued')
            ->assertJsonPath('deliveries.0.recipient', 'B***@Example.com');
        $delivery = InvoiceDelivery::query()->firstOrFail();
        $this->assertSame($tenantId, $delivery->tenant_id);
        $this->assertSame($invoice->id, $delivery->invoice_id);
        $this->assertSame(DeliveryStatus::Queued, $delivery->status);
        $this->assertSame('Buyer@Example.com', $delivery->recipient);
        $this->assertSame(64, strlen((string) $delivery->recipient_hash));
        $this->assertSame($manager->id, $delivery->actor_id);
        Queue::assertPushed(SendInvoiceDeliveryMail::class, static fn (SendInvoiceDeliveryMail $job): bool => $job->tenantId === $tenantId && $job->deliveryId === $delivery->id);
        $this->assertStringNotContainsString('Buyer@Example.com', (string) json_encode(DB::table('invoicingmail_deliveries')->first()));
    }

    public function test_up_to_three_distinct_recipients_each_get_a_delivery(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), [
            'recipients' => ['a@example.com', 'b@example.com', 'A@example.com', 'c@example.com'],
        ])->assertStatus(202)->assertJsonCount(3, 'deliveries');

        $this->assertSame(3, InvoiceDelivery::query()->count());
        Queue::assertPushed(SendInvoiceDeliveryMail::class, 3);
    }

    public function test_the_audit_log_holds_hashes_but_never_the_address(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['secret.person@example.com']])->assertStatus(202);

        $rows = DB::table('core_audit_logs')->where('action', 'invoicing.invoice.send_requested')->get();
        $this->assertCount(1, $rows);
        $this->assertStringNotContainsString('secret.person', (string) json_encode($rows));
        $this->assertStringContainsString((string) InvoiceDelivery::query()->value('recipient_hash'), (string) json_encode($rows));
    }

    public function test_it_is_unavailable_without_the_flag(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        $this->disableFeature(InvoiceDeliveries::FLAG);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])->assertNotFound();
        $this->actingAs($manager)->getJson($this->historyUrl($invoice))->assertNotFound();
        $this->assertSame(0, InvoiceDelivery::query()->count());
    }

    public function test_the_list_page_tells_the_ui_whether_the_e_mail_sending_is_available(): void
    {
        [$tenantId, $manager] = $this->deliveryTenant();

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('deliveryEmailEnabled', true));

        $this->disableFeature(InvoiceDeliveries::FLAG);

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('deliveryEmailEnabled', false));

        $this->enableFeature(InvoiceDeliveries::FLAG);
        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, InvoiceDeliveries::MODULE);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('deliveryEmailEnabled', false));
    }

    public function test_it_is_refused_without_the_module_entitlement(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, InvoiceDeliveries::MODULE);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])->assertForbidden();
        $this->assertSame(0, InvoiceDelivery::query()->count());
    }

    public function test_cashiers_and_accountants_cannot_send_and_cashiers_cannot_read_the_history(): void
    {
        [$tenantId, $cashier, $invoice] = $this->deliveryTenant(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])->assertForbidden();
        $this->actingAs($cashier)->getJson($this->historyUrl($invoice))->assertForbidden();
        $this->assertSame(0, InvoiceDelivery::query()->count());
    }

    public function test_accountants_can_read_the_history_but_cannot_send_or_resend(): void
    {
        [$tenantId, $accountant, $invoice] = $this->deliveryTenant(SystemRole::Accountant);
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Failed);

        $this->actingAs($accountant)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])->assertForbidden();
        $this->actingAs($accountant)->postJson($this->resendUrl($invoice, $delivery))->assertForbidden();
        $this->actingAs($accountant)->getJson($this->historyUrl($invoice))->assertOk()->assertJsonCount(1, 'deliveries');
    }

    public function test_another_tenant_cannot_reach_the_invoice_or_the_history(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Failed);
        [$otherTenantId, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->enableModuleForTenant($otherTenantId, InvoiceDeliveries::MODULE);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($otherManager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])->assertNotFound();
        $this->actingAs($otherManager)->getJson($this->historyUrl($invoice))->assertNotFound();
        $this->actingAs($otherManager)->postJson($this->resendUrl($invoice, $delivery))->assertNotFound();
        $this->assertSame(1, InvoiceDelivery::withoutTenantScope()->count());
    }

    public function test_the_history_lists_only_the_deliveries_of_the_invoice_with_masked_addresses(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        $this->queuedDelivery($tenantId, $invoice, 'first@example.com', DeliveryStatus::Delivered);
        $other = $this->storedInvoice($tenantId, $manager, 'other');
        $this->queuedDelivery($tenantId, $other, 'second@example.com');
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)->getJson($this->historyUrl($invoice))->assertOk();

        $response->assertJsonCount(1, 'deliveries')->assertJsonPath('deliveries.0.recipient', 'f***@example.com');
        $this->assertStringNotContainsString('first@example.com', (string) $response->getContent());
    }

    public function test_only_issued_invoices_with_a_stored_pdf_can_be_sent(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $draftId = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');

        $this->actingAs($manager)->postJson(route('invoicing.deliveries.store', ['invoice' => $draftId]), ['recipients' => ['buyer@example.com']])
            ->assertStatus(422)->assertJsonValidationErrors('delivery');

        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['pdf_deleted_at' => now()]);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])
            ->assertStatus(422)->assertJsonValidationErrors('delivery');
        $this->assertSame(0, InvoiceDelivery::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_pdf_over_the_size_limit_is_refused(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        config(['invoicing.delivery.max_pdf_bytes' => 10]);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])
            ->assertStatus(422)->assertJsonValidationErrors('delivery');
        $this->assertSame(0, InvoiceDelivery::query()->count());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'no recipients' => [['recipients' => []], 'recipients'];
        yield 'too many recipients' => [['recipients' => ['a@example.com', 'b@example.com', 'c@example.com', 'd@example.com']], 'recipients'];
        yield 'not an address' => [['recipients' => ['not-an-address']], 'recipients'];
        yield 'header injection' => [['recipients' => ["a@example.com\nBcc: x@example.com"]], 'recipients'];
        yield 'two addresses in one' => [['recipients' => ['a@example.com,b@example.com']], 'recipients'];
        yield 'html message' => [['recipients' => ['a@example.com'], 'message' => 'Hello <b>there</b>'], 'message'];
        yield 'link in message' => [['recipients' => ['a@example.com'], 'message' => 'Pay at https://evil.example/pay'], 'message'];
        yield 'bare domain link' => [['recipients' => ['a@example.com'], 'message' => 'See www.evil.example'], 'message'];
        yield 'address in message' => [['recipients' => ['a@example.com'], 'message' => 'Write to boss@evil.example'], 'message'];
        yield 'message too long' => [['recipients' => ['a@example.com'], 'message' => str_repeat('a', 1001)], 'message'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidRequests')]
    public function test_invalid_requests_are_refused_without_creating_deliveries(array $payload, string $field): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), $payload)->assertStatus(422)->assertJsonValidationErrors($field);

        $this->assertSame(0, InvoiceDelivery::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_blocked_address_is_refused_until_it_is_corrected(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();
        $hash = $this->app->make(MailSuppressions::class)->addressHash('bounced@example.com');
        DeliveryBlock::query()->create(['recipient_hash' => $hash, 'reason' => 'bounced', 'created_at' => now()]);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['Bounced@Example.com']])
            ->assertStatus(422)->assertJsonValidationErrors('recipients');
        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['corrected@example.com']])->assertStatus(202);

        $this->assertSame(1, InvoiceDelivery::query()->count());
        $this->assertSame($tenantId, (int) DeliveryBlock::query()->value('tenant_id'));
    }

    public function test_a_block_of_one_tenant_does_not_stop_another_tenant(): void
    {
        $this->deliveryTenant();
        $hash = $this->app->make(MailSuppressions::class)->addressHash('shared@example.com');
        DeliveryBlock::query()->create(['recipient_hash' => $hash, 'reason' => 'bounced', 'created_at' => now()]);
        [, $otherManager, $otherInvoice] = $this->deliveryTenant();
        Queue::fake();

        $this->actingAs($otherManager)->postJson($this->storeUrl($otherInvoice), ['recipients' => ['shared@example.com']])->assertStatus(202);
    }

    public function test_sending_is_rate_limited_per_invoice(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        config(['invoicing.delivery.per_invoice_per_hour' => 2]);
        Queue::fake();

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['a@example.com']])->assertStatus(202);
        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['b@example.com']])->assertStatus(202);
        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['c@example.com']])->assertStatus(429);

        $this->assertSame(2, InvoiceDelivery::query()->count());
    }

    public function test_a_refused_request_does_not_keep_its_reservation_and_the_counters_never_exceed_the_limits(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        config(['invoicing.delivery.per_invoice_per_hour' => 2, 'invoicing.delivery.per_tenant_per_hour' => 10]);
        Queue::fake();
        $invoiceKey = 'invoicing-delivery:invoice:'.$tenantId.':'.$invoice->id;
        $tenantKey = 'invoicing-delivery:tenant:'.$tenantId;

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['a@example.com', 'b@example.com', 'c@example.com']])->assertStatus(429);

        $this->assertSame(0, RateLimiter::attempts($invoiceKey));
        $this->assertSame(0, RateLimiter::attempts($tenantKey));

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['a@example.com', 'b@example.com']])->assertStatus(202);
        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['c@example.com']])->assertStatus(429);

        $this->assertSame(2, RateLimiter::attempts($invoiceKey));
        $this->assertSame(2, RateLimiter::attempts($tenantKey));
        $this->assertSame(2, InvoiceDelivery::query()->count());
    }

    public function test_the_tenant_limit_is_enforced_across_invoices_and_released_on_refusal(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        $second = $this->storedInvoice($tenantId, $manager, 'second');
        config(['invoicing.delivery.per_invoice_per_hour' => 5, 'invoicing.delivery.per_tenant_per_hour' => 2]);
        Queue::fake();
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['a@example.com']])->assertStatus(202);
        $this->actingAs($manager)->postJson($this->storeUrl($second), ['recipients' => ['b@example.com']])->assertStatus(202);
        $this->actingAs($manager)->postJson($this->storeUrl($second), ['recipients' => ['c@example.com']])->assertStatus(429);

        $this->assertSame(2, RateLimiter::attempts('invoicing-delivery:tenant:'.$tenantId));
        $this->assertSame(1, RateLimiter::attempts('invoicing-delivery:invoice:'.$tenantId.':'.$second->id));
    }

    public function test_a_failing_queue_does_not_turn_the_request_into_an_error_and_the_delivery_stays_recoverable(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant();
        $this->mock(Dispatcher::class, static function (MockInterface $mock): void {
            $mock->shouldReceive('dispatch')->andThrow(new RuntimeException('redis down'));
        });

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['buyer@example.com']])
            ->assertStatus(202)
            ->assertJsonPath('deliveries.0.status', 'queued');

        $this->assertSame(DeliveryStatus::Queued, InvoiceDelivery::query()->firstOrFail()->status);
    }

    public function test_the_controller_answers_not_found_for_an_invoice_of_another_tenant_instead_of_failing(): void
    {
        [, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery((int) $invoice->tenant_id, $invoice, status: DeliveryStatus::Failed);
        [$otherTenantId, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->enableModuleForTenant($otherTenantId, InvoiceDeliveries::MODULE);
        $this->actAsTenant($otherTenantId);
        $this->actingAs($otherManager);
        $controller = $this->app->make(InvoiceDeliveryController::class);

        try {
            $controller->index($invoice);
            $this->fail('A foreign invoice must be answered with 404.');
        } catch (NotFoundHttpException) {
            $this->addToAssertionCount(1);
        }

        try {
            $controller->resend(Request::create('/'), $invoice, $delivery);
            $this->fail('A foreign invoice must be answered with 404.');
        } catch (NotFoundHttpException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_exceeding_the_monthly_quota_warns_but_still_sends(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant(emailLimit: 1);
        Queue::fake();
        $this->queuedDelivery($tenantId, $invoice, 'old@example.com', DeliveryStatus::Delivered);

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['new@example.com']])
            ->assertStatus(202)
            ->assertJsonPath('over_quota', true)
            ->assertJsonPath('deliveries.0.status', 'queued');

        $this->assertSame(2, InvoiceDelivery::query()->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', InvoiceDeliveries::QUOTA_AUDIT_ACTION)->count());
    }

    public function test_an_unlimited_plan_never_warns(): void
    {
        [, $manager, $invoice] = $this->deliveryTenant(emailLimit: null);
        Queue::fake();

        $this->actingAs($manager)->postJson($this->storeUrl($invoice), ['recipients' => ['a@example.com']])
            ->assertStatus(202)->assertJsonPath('over_quota', false);
    }

    public function test_a_failed_delivery_can_be_resent_as_a_new_attempt(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();
        $failed = $this->queuedDelivery($tenantId, $invoice, 'buyer@example.com', DeliveryStatus::Failed);

        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $failed))
            ->assertStatus(202)
            ->assertJsonPath('deliveries.0.attempt_of_delivery_id', $failed->id)
            ->assertJsonPath('deliveries.0.status', 'queued');

        $this->assertSame(2, InvoiceDelivery::query()->count());
        $this->assertSame(DeliveryStatus::Failed, $failed->fresh()?->status);
        Queue::assertPushed(SendInvoiceDeliveryMail::class, 1);
    }

    public function test_a_delivery_in_progress_a_cleared_address_and_a_blocked_address_cannot_be_resent(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        Queue::fake();
        $queued = $this->queuedDelivery($tenantId, $invoice, 'queued@example.com');
        $sending = $this->queuedDelivery($tenantId, $invoice, 'sending@example.com', DeliveryStatus::Sending);
        $cleared = $this->queuedDelivery($tenantId, $invoice, 'cleared@example.com', DeliveryStatus::Failed);
        $cleared->forceFill(['recipient' => null, 'recipient_hash' => null, 'recipient_cleared_at' => now()])->save();
        $bouncedHash = $this->app->make(MailSuppressions::class)->addressHash('bounced@example.com');
        $bounced = $this->queuedDelivery($tenantId, $invoice, 'bounced@example.com', DeliveryStatus::Bounced, $bouncedHash);
        DeliveryBlock::query()->create(['recipient_hash' => $bouncedHash, 'reason' => 'bounced', 'created_at' => now()]);

        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $queued))->assertStatus(422);
        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $cleared))->assertStatus(422);
        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $bounced))->assertStatus(422)->assertJsonValidationErrors('recipients');

        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $sending))->assertStatus(422);

        $this->assertSame(4, InvoiceDelivery::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_delivery_of_another_invoice_cannot_be_resent_through_this_one(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();
        $other = $this->storedInvoice($tenantId, $manager, 'other');
        $delivery = $this->queuedDelivery($tenantId, $other, 'buyer@example.com', DeliveryStatus::Failed);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson($this->resendUrl($invoice, $delivery))->assertNotFound();
    }

    public function test_the_pdf_download_is_audited_without_personal_data(): void
    {
        [$tenantId, $manager, $invoice] = $this->deliveryTenant();

        $this->actingAs($manager)->get(route('invoicing.pdf', ['invoice' => $invoice->id]))->assertOk();

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.pdf_downloaded',
            'tenant_id' => $tenantId,
            'subject_id' => $invoice->id,
        ]);
        $this->assertStringNotContainsString('Kiss Anna', (string) json_encode(DB::table('core_audit_logs')->where('action', 'invoicing.invoice.pdf_downloaded')->get()));
    }

    private function storeUrl(Invoice $invoice): string
    {
        return route('invoicing.deliveries.store', ['invoice' => $invoice->id]);
    }

    private function historyUrl(Invoice $invoice): string
    {
        return route('invoicing.deliveries.index', ['invoice' => $invoice->id]);
    }

    private function resendUrl(Invoice $invoice, InvoiceDelivery $delivery): string
    {
        return route('invoicing.deliveries.resend', ['invoice' => $invoice->id, 'delivery' => $delivery->id]);
    }
}
