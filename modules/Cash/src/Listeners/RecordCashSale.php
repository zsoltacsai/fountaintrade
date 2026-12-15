<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Listeners;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Support\CashGate;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Events\SaleCompleted;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordCashSale
{
    public function __construct(
        private CashBook $cash,
        private CashGate $gate,
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(SaleCompleted $event): void
    {
        if ($event->paymentMethod !== PaymentMethod::Cash) {
            return;
        }

        $reference = '#'.$event->saleId;

        try {
            $amount = Money::ofMinor($event->grossTotal + $event->roundingTotal, $event->currencyCode)->majorAmount();

            $movement = $this->cash->recordSale($event->locationId, $amount, $reference, $event->actorId, $event->occurredAt);

            if ($movement === null && $this->gate->enabledForPos()) {
                $this->logger->error('cash.sale_movement_failed', [
                    'tenant_id' => $event->tenantId,
                    'sale_id' => $event->saleId,
                    'location_id' => $event->locationId,
                    'reference' => $reference,
                    'reason' => 'no_active_register',
                ]);

                $this->recordMiss($event, $reference, 'no_active_register');
            }
        } catch (Throwable $exception) {
            $reason = $exception instanceof CashOperationRejected ? $exception->reason : $exception::class;

            $this->logger->error('cash.sale_movement_failed', [
                'tenant_id' => $event->tenantId,
                'sale_id' => $event->saleId,
                'location_id' => $event->locationId,
                'reference' => $reference,
                'reason' => $reason,
            ]);

            $this->recordMiss($event, $reference, $reason);
        }
    }

    private function recordMiss(SaleCompleted $event, string $reference, string $reason): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'cash.sale_movement.missed',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'pos_sale',
                subjectId: $event->saleId,
                context: [
                    'location_id' => $event->locationId,
                    'reference' => $reference,
                    'amount' => $event->grossTotal + $event->roundingTotal,
                    'currency' => $event->currencyCode,
                    'reason' => $reason,
                    'sale_occurred_at' => $event->occurredAt->toIso8601String(),
                ],
                occurredAt: now()->toImmutable(),
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }
}
