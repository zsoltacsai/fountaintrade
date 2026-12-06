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
        ],
        'active' => [
            'granted' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Canceled,
        ],
        'canceled' => [
            'granted' => SubscriptionStatus::Active,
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
