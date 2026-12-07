<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Listeners;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Events\SaleCompleted;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordCashSale
{
    public function __construct(
        private CashBook $cash,
        private LoggerInterface $logger,
    ) {}

    public function handle(SaleCompleted $event): void
    {
        if ($event->paymentMethod !== PaymentMethod::Cash) {
            return;
        }

        try {
            $amount = Money::ofMinor($event->grossTotal + $event->roundingTotal, $event->currencyCode)->majorAmount();

            $this->cash->recordSale($event->locationId, $amount, '#'.$event->saleId, $event->actorId);
        } catch (Throwable $exception) {
            $this->logger->error('cash.sale_movement_failed', [
                'sale_id' => $event->saleId,
                'error' => $exception::class,
            ]);
        }
    }
}
