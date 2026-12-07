<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Subscriptions\SubscriptionStateMachine;
use FountainTrade\Billing\Subscriptions\SubscriptionTransition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LifecycleTransitionsTest extends TestCase
{
    /**
     * @return iterable<string, array{SubscriptionStatus|null, SubscriptionTransition, SubscriptionStatus}>
     */
    public static function allowed(): iterable
    {
        yield 'trial starts' => [null, SubscriptionTransition::StartTrial, SubscriptionStatus::Trialing];
        yield 'trial expires' => [SubscriptionStatus::Trialing, SubscriptionTransition::ExpireTrial, SubscriptionStatus::Suspended];
        yield 'payment fails' => [SubscriptionStatus::Active, SubscriptionTransition::FailPayment, SubscriptionStatus::PastDue];
        yield 'payment recovers' => [SubscriptionStatus::PastDue, SubscriptionTransition::RecoverPayment, SubscriptionStatus::Active];
        yield 'grace expires' => [SubscriptionStatus::PastDue, SubscriptionTransition::ExpireGrace, SubscriptionStatus::Suspended];
        yield 'comp expires' => [SubscriptionStatus::Active, SubscriptionTransition::ExpireComp, SubscriptionStatus::Suspended];
        yield 'admin suspends' => [SubscriptionStatus::Active, SubscriptionTransition::Suspend, SubscriptionStatus::Suspended];
        yield 'admin reactivates' => [SubscriptionStatus::Suspended, SubscriptionTransition::Reactivate, SubscriptionStatus::Active];
        yield 'payment ends suspension' => [SubscriptionStatus::Suspended, SubscriptionTransition::RecoverPayment, SubscriptionStatus::Active];
        yield 'grant from suspended' => [SubscriptionStatus::Suspended, SubscriptionTransition::Grant, SubscriptionStatus::Active];
        yield 'grant from trial' => [SubscriptionStatus::Trialing, SubscriptionTransition::Grant, SubscriptionStatus::Active];
    }

    #[DataProvider('allowed')]
    public function test_allowed_transitions(?SubscriptionStatus $from, SubscriptionTransition $transition, SubscriptionStatus $to): void
    {
        $machine = new SubscriptionStateMachine;

        $this->assertTrue($machine->allows($from, $transition));
        $this->assertSame($to, $machine->next($from, $transition));
    }

    /**
     * @return iterable<string, array{SubscriptionStatus|null, SubscriptionTransition}>
     */
    public static function refused(): iterable
    {
        yield 'trial twice' => [SubscriptionStatus::Trialing, SubscriptionTransition::StartTrial];
        yield 'trial over a subscription' => [SubscriptionStatus::Active, SubscriptionTransition::StartTrial];
        yield 'expire an active trial' => [SubscriptionStatus::Active, SubscriptionTransition::ExpireTrial];
        yield 'fail a suspended subscription' => [SubscriptionStatus::Suspended, SubscriptionTransition::FailPayment];
        yield 'recover without a failure' => [SubscriptionStatus::Active, SubscriptionTransition::RecoverPayment];
        yield 'expire grace when active' => [SubscriptionStatus::Active, SubscriptionTransition::ExpireGrace];
        yield 'reactivate an active one' => [SubscriptionStatus::Active, SubscriptionTransition::Reactivate];
        yield 'reactivate a canceled one' => [SubscriptionStatus::Canceled, SubscriptionTransition::Reactivate];
        yield 'suspend nothing' => [null, SubscriptionTransition::Suspend];
        yield 'cancel nothing' => [null, SubscriptionTransition::Cancel];
    }

    #[DataProvider('refused')]
    public function test_refused_transitions(?SubscriptionStatus $from, SubscriptionTransition $transition): void
    {
        $machine = new SubscriptionStateMachine;

        $this->assertFalse($machine->allows($from, $transition));
        $this->expectException(InvalidSubscriptionTransition::class);

        $machine->next($from, $transition);
    }
}
