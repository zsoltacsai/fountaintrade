<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\DeliveryBlock;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use Illuminate\Database\QueryException;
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
            InvoiceDelivery::forTenant($delivery->tenant_id, fn () => $this->apply($delivery->id, $event));
        } catch (Throwable $exception) {
            $this->logger->error('invoicing.delivery_status_failed', [
                'delivery_id' => $deliveryId,
                'error' => $exception::class,
            ]);
        }
    }

    private function apply(int $deliveryId, MailDeliveryStatusChanged $event): void
    {
        $delivery = InvoiceDelivery::query()->find($deliveryId);

        if ($delivery === null) {
            return;
        }

        if (InvoiceDeliveryEvent::query()->where('provider_event_id', $event->providerEventId)->exists()) {
            return;
        }

        $status = DeliveryStatus::fromMail($event->status);

        try {
            InvoiceDeliveryEvent::query()->create([
                'delivery_id' => $delivery->id,
                'type' => $status->value,
                'provider_event_id' => $event->providerEventId,
                'detail' => $event->detail === null ? null : mb_substr($event->detail, 0, 255),
                'occurred_at' => $event->occurredAt,
                'created_at' => $event->occurredAt,
            ]);
        } catch (QueryException) {
            return;
        }

        $changes = [];

        if ($delivery->provider_message_id === null) {
            $changes['provider_message_id'] = $event->providerMessageId;
        }

        if ($status->rank() > $delivery->status->rank()) {
            $changes['status'] = $status;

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
