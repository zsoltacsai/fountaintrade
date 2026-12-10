<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use PHPUnit\Framework\TestCase;

final class PurchaseReceivedEventTest extends TestCase
{
    public function test_the_audit_context_has_no_order_id_for_a_standalone_receipt(): void
    {
        $context = $this->event(null)->toAuditContext();

        $this->assertArrayNotHasKey('order_id', $context);
        $this->assertSame(7, $context['receipt_id']);
    }

    public function test_the_audit_context_carries_the_order_id_of_an_order_receipt(): void
    {
        $this->assertSame(42, $this->event(42)->toAuditContext()['order_id'] ?? null);
    }

    private function event(?int $orderId): PurchaseReceived
    {
        return new PurchaseReceived(
            tenantId: 1,
            receiptId: 7,
            supplierId: null,
            locationId: 3,
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            actorId: null,
            occurredAt: CarbonImmutable::parse('2026-12-10 10:00:00'),
            orderId: $orderId,
        );
    }
}
