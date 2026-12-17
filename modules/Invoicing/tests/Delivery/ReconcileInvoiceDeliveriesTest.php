<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ReconcileInvoiceDeliveriesTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_a_delivery_stuck_as_queued_is_dispatched_again_and_a_fresh_one_is_left_alone(): void
    {
        Queue::fake();
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $stuck = $this->queuedDelivery($tenantId, $invoice, 'stuck@example.com');
        $stuck->forceFill(['queued_at' => now()->subMinutes(11)])->save();
        $fresh = $this->queuedDelivery($tenantId, $invoice, 'fresh@example.com');

        $this->assertSame(0, Artisan::call('ft:invoicing:reconcile-deliveries'));

        Queue::assertPushed(SendInvoiceDeliveryMail::class, 1);
        Queue::assertPushed(SendInvoiceDeliveryMail::class, static fn (SendInvoiceDeliveryMail $job): bool => $job->tenantId === $tenantId && $job->deliveryId === $stuck->id);
        $this->assertSame(DeliveryStatus::Queued, $stuck->fresh()?->status);
        $this->assertSame(DeliveryStatus::Queued, $fresh->fresh()?->status);
    }

    public function test_a_delivery_queued_for_too_long_is_closed_instead_of_dispatched(): void
    {
        Queue::fake();
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $old = $this->queuedDelivery($tenantId, $invoice);
        $old->forceFill(['queued_at' => now()->subHours(25)])->save();

        Artisan::call('ft:invoicing:reconcile-deliveries');

        Queue::assertNothingPushed();
        $fresh = $old->fresh();
        $this->assertSame(DeliveryStatus::Failed, $fresh?->status);
        $this->assertSame('dispatch_expired', $fresh->failure_code);
        $this->assertSame(1, InvoiceDeliveryEvent::query()->where('delivery_id', $old->id)->where('type', 'failed')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.delivery_failed')->count());
    }

    public function test_a_delivery_stuck_while_sending_becomes_unconfirmed_and_is_not_sent_again(): void
    {
        Queue::fake();
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $stuck = $this->queuedDelivery($tenantId, $invoice, 'stuck@example.com', DeliveryStatus::Sending);
        $stuck->forceFill(['claimed_at' => now()->subMinutes(31), 'attempt_token' => 'token'])->save();
        $recent = $this->queuedDelivery($tenantId, $invoice, 'recent@example.com', DeliveryStatus::Sending);
        $recent->forceFill(['claimed_at' => now()->subMinutes(5), 'attempt_token' => 'token'])->save();

        Artisan::call('ft:invoicing:reconcile-deliveries');

        Queue::assertNothingPushed();
        $this->assertSame('send_unconfirmed', $stuck->fresh()?->failure_code);
        $this->assertSame(DeliveryStatus::Failed, $stuck->fresh()->status);
        $this->assertSame(DeliveryStatus::Sending, $recent->fresh()?->status);
    }

    public function test_it_works_across_tenants_and_a_dry_run_changes_nothing(): void
    {
        Queue::fake();
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $one = $this->queuedDelivery($tenantId, $invoice);
        $one->forceFill(['queued_at' => now()->subMinutes(20)])->save();
        [$otherTenantId, , $otherInvoice] = $this->deliveryTenant();
        $two = $this->queuedDelivery($otherTenantId, $otherInvoice);
        $two->forceFill(['queued_at' => now()->subHours(30)])->save();

        Artisan::call('ft:invoicing:reconcile-deliveries', ['--dry-run' => true]);

        Queue::assertNothingPushed();
        $this->assertStringContainsString('Would have: 1 queued deliveries re-dispatched, 0 sending deliveries marked unconfirmed, 1 queued deliveries expired.', Artisan::output());
        $this->assertSame(2, InvoiceDelivery::withoutTenantScope()->where('status', 'queued')->count());

        Artisan::call('ft:invoicing:reconcile-deliveries');

        Queue::assertPushed(SendInvoiceDeliveryMail::class, 1);
        $this->assertSame('dispatch_expired', InvoiceDelivery::withoutTenantScope()->whereKey($two->id)->value('failure_code'));
    }
}
