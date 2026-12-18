<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailTracking;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use FountainTrade\Invoicing\Delivery\DeliveryFailures;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ApplyMailDeliveryStatus
{
    public function __construct(private AuditLog $audit, private LoggerInterface $logger) {}

    public function handle(MailDeliveryStatusChanged $event): void
    {
        $deliveryId = $this->deliveryId($event->reference);

        if ($deliveryId === null) {
            return;
        }

        $delivery = InvoiceDelivery::withoutTenantScope()->find($deliveryId);

        if ($delivery === null) {
            return;
        }

        try {
            InvoiceDelivery::forTenant($delivery->tenant_id, fn () => $this->apply($delivery->tenant_id, $delivery->id, $event));
        } catch (Throwable $exception) {
            $this->logger->error('invoicing.delivery_status_failed', [
                'delivery_id' => $deliveryId,
                'error' => $exception::class,
            ]);
        }
    }

    private function apply(int $tenantId, int $deliveryId, MailDeliveryStatusChanged $event): void
    {
        $delivery = InvoiceDelivery::query()->where('tenant_id', $tenantId)->find($deliveryId);

        if ($delivery === null) {
            return;
        }

        $status = DeliveryStatus::fromMail($event->status);

        if (! InvoiceDeliveryEvent::record(
            $delivery->id,
            $status->value,
            $event->occurredAt,
            $event->detail,
            $event->providerEventId,
            $event->providerMessageId,
        )) {
            return;
        }

        $changes = [];

        if ($delivery->provider_message_id === null) {
            $changes['provider_message_id'] = $event->providerMessageId;
        }

        $reconciles = $delivery->status === DeliveryStatus::Failed
            && $delivery->failure_code === DeliveryFailures::SEND_UNCONFIRMED
            && ! $status->isProblem();

        if ($reconciles) {
            $changes['status'] = $status;
            $changes['failure_code'] = null;
            $changes['failed_at'] = null;
            $changes['tracking'] = $delivery->tracking ?? MailTracking::Tracked->value;
            $changes['sent_at'] = $delivery->sent_at ?? $event->occurredAt;

            if ($status === DeliveryStatus::Delivered) {
                $changes['delivered_at'] = $event->occurredAt;
            }
        } elseif ($status->rank() > $delivery->status->rank()) {
            $changes['status'] = $status;

            if ($delivery->tracking === null && ! $status->isProblem()) {
                $changes['tracking'] = MailTracking::Tracked->value;
                $changes['sent_at'] = $delivery->sent_at ?? $event->occurredAt;
            }

            if ($status === DeliveryStatus::Delivered) {
                $changes['delivered_at'] = $event->occurredAt;
            }

            if ($status->isProblem()) {
                $changes['failed_at'] = $event->occurredAt;
                $changes['failure_code'] = $status->value;
            }
        }

        if ($changes !== []) {
            $delivery->forceFill($changes)->save();
        }

        if ($event->status === MailDeliveryStatus::Complained || ($event->status === MailDeliveryStatus::Bounced && $event->permanent)) {
            $this->block($delivery, $event->status === MailDeliveryStatus::Complained ? 'complained' : 'bounced');
        }

        if ($status->isProblem() && isset($changes['status'])) {
            $this->audit->record(new AuditEntry(
                action: 'invoicing.invoice.delivery_failed',
                tenantId: $delivery->tenant_id,
                subjectType: 'invoicing_invoice',
                subjectId: $delivery->invoice_id,
                context: ['delivery_id' => $delivery->id, 'failure_code' => $status->value, 'permanent' => $event->permanent],
                occurredAt: $event->occurredAt,
            ));
        }

        if (isset($changes['status']) && in_array($status, [DeliveryStatus::Bounced, DeliveryStatus::Complained], true)) {
            $this->logger->warning('invoicing.delivery.bounced', [
                'tenant_id' => $delivery->tenant_id,
                'invoice_id' => $delivery->invoice_id,
                'delivery_id' => $delivery->id,
                'status' => $status->value,
                'permanent' => $event->permanent,
            ]);
        }
    }

    private function block(InvoiceDelivery $delivery, string $reason): void
    {
        if ($delivery->recipient_hash === null) {
            return;
        }

        DeliveryBlock::query()->firstOrCreate(
            ['recipient_hash' => $delivery->recipient_hash],
            ['reason' => $reason, 'delivery_id' => $delivery->id, 'created_at' => now()],
        );
    }

    private function deliveryId(?string $reference): ?int
    {
        $prefix = SendInvoiceDeliveryMail::REFERENCE_PREFIX;

        if ($reference === null || preg_match('/^'.preg_quote($prefix, '/').'(\d{1,18})$/', $reference, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
