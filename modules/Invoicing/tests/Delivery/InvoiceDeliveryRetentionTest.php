<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use FountainTrade\Invoicing\Privacy\InvoicingTenantData;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceDeliveryRetentionTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_the_prune_command_clears_old_addresses_and_keeps_the_status(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $old = $this->queuedDelivery($tenantId, $invoice, 'old@example.com', DeliveryStatus::Delivered);
        $old->forceFill(['queued_at' => now()->subDays(731), 'message' => 'old message'])->save();
        $recent = $this->queuedDelivery($tenantId, $invoice, 'recent@example.com', DeliveryStatus::Delivered);
        DB::table('invoicingmail_events')->insert(['tenant_id' => $tenantId, 'delivery_id' => $old->id, 'type' => 'bounced', 'detail' => 'mailbox old@example.com full', 'occurred_at' => now(), 'created_at' => now()]);
        DeliveryBlock::query()->create(['recipient_hash' => str_repeat('a', 64), 'reason' => 'bounced', 'created_at' => now()->subDays(731)]);
        DeliveryBlock::query()->create(['recipient_hash' => str_repeat('b', 64), 'reason' => 'bounced', 'created_at' => now()]);

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-deliveries'));

        $this->actAsTenant($tenantId);
        $clearedOld = $old->fresh();
        $this->assertNull($clearedOld?->recipient);
        $this->assertNull($clearedOld?->recipient_hash);
        $this->assertNull($clearedOld?->message);
        $this->assertNotNull($clearedOld?->recipient_cleared_at);
        $this->assertSame(DeliveryStatus::Delivered, $clearedOld->status);
        $this->assertSame('recent@example.com', $recent->fresh()?->recipient);
        $this->assertNull(InvoiceDeliveryEvent::query()->where('delivery_id', $old->id)->value('detail'));
        $this->assertSame([str_repeat('b', 64)], DeliveryBlock::query()->pluck('recipient_hash')->all());
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $old = $this->queuedDelivery($tenantId, $invoice, 'old@example.com');
        $old->forceFill(['queued_at' => now()->subDays(900)])->save();

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-deliveries', ['--dry-run' => true]));

        $this->actAsTenant($tenantId);
        $this->assertSame('old@example.com', $old->fresh()?->recipient);
    }

    public function test_tenant_erasure_removes_the_delivery_data_of_that_tenant_only(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $this->queuedDelivery($tenantId, $invoice);
        DeliveryBlock::query()->create(['recipient_hash' => str_repeat('c', 64), 'reason' => 'bounced', 'created_at' => now()]);
        [$otherTenantId, , $otherInvoice] = $this->deliveryTenant();
        $this->queuedDelivery($otherTenantId, $otherInvoice);

        $this->app->make(InvoicingTenantData::class)->eraseTenant($tenantId);

        $this->assertSame(0, InvoiceDelivery::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DeliveryBlock::withoutTenantScope()->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, InvoiceDelivery::withoutTenantScope()->where('tenant_id', $otherTenantId)->count());
    }

    public function test_the_retention_rule_is_enforced_by_the_command(): void
    {
        $rules = array_column((array) config('core_retention.rules'), null, 'id');

        $this->assertSame('ft:invoicing:prune-deliveries', $rules['invoicing.deliveries']['enforced_by']);
        $this->assertSame(730, config('invoicing.delivery.retention_days'));
    }
}
