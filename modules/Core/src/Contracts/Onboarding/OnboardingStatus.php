<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Onboarding;

enum OnboardingStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Skipped = 'skipped';
}
