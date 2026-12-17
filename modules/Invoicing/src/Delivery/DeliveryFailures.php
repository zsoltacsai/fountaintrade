<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use Psr\Log\LoggerInterface;

final readonly class DeliveryFailures
{
    public const string SEND_UNCONFIRMED = 'send_unconfirmed';

    public const string DISPATCH_EXPIRED = 'dispatch_expired';

    public function __construct(private AuditLog $audit, private LoggerInterface $logger) {}

    public function fail(int $tenantId, int $deliveryId, string $code, ?string $exceptionClass = null): bool
    {
        return (bool) InvoiceDelivery::forTenant($tenantId, function () use ($tenantId, $deliveryId, $code, $exceptionClass): bool {
            $now = CarbonImmutable::now();

            $updated = InvoiceDelivery::query()
                ->whereKey($deliveryId)
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [DeliveryStatus::Queued->value, DeliveryStatus::Sending->value])
                ->update(['status' => DeliveryStatus::Failed->value, 'failure_code' => $code, 'failed_at' => $now]);

            if ($updated === 0) {
                return false;
            }

            $invoiceId = InvoiceDelivery::query()->whereKey($deliveryId)->where('tenant_id', $tenantId)->value('invoice_id');

            InvoiceDeliveryEvent::record($deliveryId, DeliveryStatus::Failed->value, $now, $code, discriminator: $code);

            $this->audit->record(new AuditEntry(
                action: 'invoicing.invoice.delivery_failed',
                tenantId: $tenantId,
                subjectType: 'invoicing_invoice',
                subjectId: is_numeric($invoiceId) ? (int) $invoiceId : null,
                context: ['delivery_id' => $deliveryId, 'failure_code' => $code],
                occurredAt: $now,
            ));

            $this->logger->warning('invoicing.delivery_failed', [
                'tenant_id' => $tenantId,
                'delivery_id' => $deliveryId,
                'failure' => $exceptionClass ?? $code,
            ]);

            return true;
        });
    }
}
