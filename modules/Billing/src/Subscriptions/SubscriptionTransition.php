<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

enum SubscriptionTransition: string
{
    case Grant = 'granted';
    case Cancel = 'canceled';
    case StartTrial = 'trial_started';
    case ExpireTrial = 'trial_expired';
    case FailPayment = 'payment_failed';
    case RecoverPayment = 'payment_succeeded';
    case ExpireGrace = 'grace_expired';
    case ExpireComp = 'comped_expired';
    case Suspend = 'suspended';
    case Reactivate = 'reactivated';
    case Activate = 'activated';
    case ChangePlan = 'plan_changed';
}
