<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class ApplyMailDeliveryStatusTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_delivered_moves_the_delivery_forward_and_a_late_sent_event_does_not_move_it_back(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Delivered, 'evt-1');
        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Sent, 'evt-2');

        $this->actAsTenant($tenantId);
        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Delivered, $fresh?->status);
        $this->assertNotNull($fresh->delivered_at);
        $this->assertSame('msg_provider', $fresh->provider_message_id);
        $this->assertSame(2, InvoiceDeliveryEvent::query()->where('delivery_id', $delivery->id)->count());
        $this->assertSame(0, DeliveryBlock::query()->count());
    }

    public function test_a_duplicate_provider_event_is_applied_once(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-dup', permanent: true);
        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-dup', permanent: true);

        $this->actAsTenant($tenantId);
        $this->assertSame(1, InvoiceDeliveryEvent::query()->where('provider_event_id', 'evt-dup')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.delivery_failed')->count());
    }

    public function test_events_without_a_provider_identifier_are_deduplicated_by_their_natural_key(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);
        $at = CarbonImmutable::parse('2026-12-17 10:00:00');

        foreach ([1, 2] as $ignored) {
            event(new MailDeliveryStatusChanged('', 'msg_provider', 'invd-'.$delivery->id, MailDeliveryStatus::Delivered, [], false, null, $at));
        }

        $this->actAsTenant($tenantId);
        $this->assertSame(1, InvoiceDeliveryEvent::query()->where('delivery_id', $delivery->id)->count());
        $this->assertTrue(InvoiceDeliveryEvent::record($delivery->id, 'bounced', $at->addSecond(), discriminator: 'a'));
        $this->assertFalse(InvoiceDeliveryEvent::record($delivery->id, 'bounced', $at->addSecond(), discriminator: 'a'));
        $this->assertTrue(InvoiceDeliveryEvent::record($delivery->id, 'bounced', $at->addSecond(), discriminator: 'b'));
    }

    public function test_a_provider_event_confirms_a_sending_delivery(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sending);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Sent, 'evt-s');

        $this->actAsTenant($tenantId);
        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Sent, $fresh?->status);
        $this->assertSame('tracked', $fresh->tracking);
        $this->assertNotNull($fresh->sent_at);
    }

    public function test_a_permanent_bounce_blocks_the_address_for_the_tenant(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, 'gone@example.com', DeliveryStatus::Sent);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-b', permanent: true);

        $this->actAsTenant($tenantId);
        $block = DeliveryBlock::query()->firstOrFail();
        $this->assertSame($delivery->recipient_hash, $block->recipient_hash);
        $this->assertSame('bounced', $block->reason);
        $this->assertSame($tenantId, $block->tenant_id);
        $this->assertSame(DeliveryStatus::Bounced, $delivery->fresh()?->status);
        $this->assertSame('bounced', $delivery->fresh()->failure_code);
    }

    public function test_a_soft_bounce_does_not_block_the_address(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-soft', permanent: false);

        $this->actAsTenant($tenantId);
        $this->assertSame(0, DeliveryBlock::query()->count());
    }

    public function test_a_complaint_blocks_the_address(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Delivered);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Complained, 'evt-c', permanent: true);

        $this->actAsTenant($tenantId);
        $this->assertSame('complained', DeliveryBlock::query()->firstOrFail()->reason);
        $this->assertSame(DeliveryStatus::Complained, $delivery->fresh()?->status);
    }

    public function test_events_with_a_foreign_or_unknown_reference_change_nothing(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);

        event(new MailDeliveryStatusChanged('evt-x', 'msg_x', 'order-12', MailDeliveryStatus::Bounced, [], true, null, CarbonImmutable::now()));
        event(new MailDeliveryStatusChanged('evt-y', 'msg_y', null, MailDeliveryStatus::Bounced, [], true, null, CarbonImmutable::now()));
        event(new MailDeliveryStatusChanged('evt-z', 'msg_z', 'invd-999999', MailDeliveryStatus::Bounced, [], true, null, CarbonImmutable::now()));

        $this->actAsTenant($tenantId);
        $this->assertSame(DeliveryStatus::Sent, $delivery->fresh()?->status);
        $this->assertSame(0, InvoiceDeliveryEvent::query()->count());
        $this->assertSame(0, DeliveryBlock::query()->count());
    }

    public function test_a_status_event_only_touches_the_tenant_of_the_delivery(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, 'one@example.com', DeliveryStatus::Sent);
        [$otherTenantId, , $otherInvoice] = $this->deliveryTenant();
        $other = $this->queuedDelivery($otherTenantId, $otherInvoice, 'one@example.com', DeliveryStatus::Sent);

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Complained, 'evt-t', permanent: true);

        $this->actAsTenant($otherTenantId);
        $this->assertSame(DeliveryStatus::Sent, $other->fresh()?->status);
        $this->assertSame(0, DeliveryBlock::query()->count());
        $this->actAsTenant($tenantId);
        $this->assertSame(1, DeliveryBlock::query()->count());
    }

    public function test_a_bounce_is_logged_with_identifiers_only(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, 'gone@example.com', DeliveryStatus::Sent);
        $logged = [];
        Log::listen(static function (MessageLogged $event) use (&$logged): void {
            if ($event->message === 'invoicing.delivery.bounced') {
                $logged[] = $event->context;
            }
        });

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-log', permanent: true);
        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Bounced, 'evt-log', permanent: true);

        $this->assertCount(1, $logged);
        $this->assertSame(['tenant_id', 'invoice_id', 'delivery_id', 'status', 'permanent'], array_keys($logged[0]));
        $this->assertSame('bounced', $logged[0]['status']);
        $this->assertStringNotContainsString('gone@example.com', json_encode($logged, JSON_THROW_ON_ERROR));
    }

    public function test_a_delivered_event_is_not_logged_as_a_bounce(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sent);
        $logged = [];
        Log::listen(static function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message;
        });

        $this->dispatchStatus($delivery->id, MailDeliveryStatus::Delivered, 'evt-ok');

        $this->assertNotContains('invoicing.delivery.bounced', $logged);
    }

    private function dispatchStatus(int $deliveryId, MailDeliveryStatus $status, string $eventId, bool $permanent = false): void
    {
        event(new MailDeliveryStatusChanged($eventId, 'msg_provider', 'invd-'.$deliveryId, $status, [], $permanent, 'detail', CarbonImmutable::now()));
    }
}
