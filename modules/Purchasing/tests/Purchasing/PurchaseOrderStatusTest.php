<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Purchasing\Purchasing\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PurchaseOrderStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{OrderStatus, OrderStatus, bool}>
     */
    public static function transitions(): iterable
    {
        $allowed = [
            'draft' => ['ordered', 'cancelled'],
            'ordered' => ['partially_received', 'received', 'cancelled'],
            'partially_received' => ['received', 'closed_short'],
            'received' => [],
            'cancelled' => [],
            'closed_short' => [],
        ];

        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                yield $from->value.' -> '.$to->value => [$from, $to, in_array($to->value, $allowed[$from->value], true)];
            }
        }
    }

    #[DataProvider('transitions')]
    public function test_only_the_defined_transitions_are_allowed(OrderStatus $from, OrderStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_only_a_draft_is_editable_and_the_end_states_are_final(): void
    {
        $this->assertTrue(OrderStatus::Draft->isEditable());
        $this->assertFalse(OrderStatus::Ordered->isEditable());
        $this->assertTrue(OrderStatus::Received->isFinal());
        $this->assertTrue(OrderStatus::Cancelled->isFinal());
        $this->assertTrue(OrderStatus::ClosedShort->isFinal());
        $this->assertFalse(OrderStatus::ClosedShort->canReceive());
        $this->assertFalse(OrderStatus::PartiallyReceived->isFinal());
    }
}
