<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;

final class SubscriptionStateMachine
{
    /**
     * @var array<string, array<string, SubscriptionStatus>>
     */
    private const array TRANSITIONS = [
        'none' => [
            'granted' => SubscriptionStatus::Active,
            'trial_started' => SubscriptionStatus::Trialing,
            'activated' => SubscriptionStatus::Active,
        ],
        'trialing' => [
            'granted' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Canceled,
            'trial_expired' => SubscriptionStatus::Suspended,
            'suspended' => SubscriptionStatus::Suspended,
            'activated' => SubscriptionStatus::Active,
        ],
        'active' => [
            'granted' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Canceled,
            'payment_failed' => SubscriptionStatus::PastDue,
            'plan_changed' => SubscriptionStatus::Active,
            'comped_expired' => SubscriptionStatus::Suspended,
            'suspended' => SubscriptionStatus::Suspended,
            'activated' => SubscriptionStatus::Active,
        ],
        'past_due' => [
            'granted' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Canceled,
            'payment_succeeded' => SubscriptionStatus::Active,
            'grace_expired' => SubscriptionStatus::Suspended,
            'suspended' => SubscriptionStatus::Suspended,
        ],
        'suspended' => [
            'granted' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Canceled,
            'payment_succeeded' => SubscriptionStatus::Active,
            'reactivated' => SubscriptionStatus::Active,
            'activated' => SubscriptionStatus::Active,
        ],
        'canceled' => [
            'granted' => SubscriptionStatus::Active,
            'activated' => SubscriptionStatus::Active,
        ],
    ];

    public function next(?SubscriptionStatus $from, SubscriptionTransition $transition): SubscriptionStatus
    {
        return self::TRANSITIONS[$from instanceof SubscriptionStatus ? $from->value : 'none'][$transition->value]
            ?? throw InvalidSubscriptionTransition::from($from, $transition->value);
    }

    public function allows(?SubscriptionStatus $from, SubscriptionTransition $transition): bool
    {
        return isset(self::TRANSITIONS[$from instanceof SubscriptionStatus ? $from->value : 'none'][$transition->value]);
    }
}
