<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Subscriptions\SubscriptionStateMachine;
use FountainTrade\Billing\Subscriptions\SubscriptionTransition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SubscriptionStateMachineTest extends TestCase
{
    /**
     * @return iterable<string, array{SubscriptionStatus|null, SubscriptionTransition, SubscriptionStatus|null}>
     */
    public static function transitions(): iterable
    {
        yield 'grant from none' => [null, SubscriptionTransition::Grant, SubscriptionStatus::Active];
        yield 'grant while active' => [SubscriptionStatus::Active, SubscriptionTransition::Grant, SubscriptionStatus::Active];
        yield 'grant after cancel' => [SubscriptionStatus::Canceled, SubscriptionTransition::Grant, SubscriptionStatus::Active];
        yield 'cancel while active' => [SubscriptionStatus::Active, SubscriptionTransition::Cancel, SubscriptionStatus::Canceled];
        yield 'cancel from none' => [null, SubscriptionTransition::Cancel, null];
        yield 'cancel while canceled' => [SubscriptionStatus::Canceled, SubscriptionTransition::Cancel, null];
    }

    #[DataProvider('transitions')]
    public function test_each_transition_is_allowed_or_rejected(?SubscriptionStatus $from, SubscriptionTransition $transition, ?SubscriptionStatus $expected): void
    {
        $machine = new SubscriptionStateMachine;

        $this->assertSame($expected instanceof SubscriptionStatus, $machine->allows($from, $transition));

        if ($expected instanceof SubscriptionStatus) {
            $this->assertSame($expected, $machine->next($from, $transition));

            return;
        }

        $this->expectException(InvalidSubscriptionTransition::class);

        $machine->next($from, $transition);
    }
}
