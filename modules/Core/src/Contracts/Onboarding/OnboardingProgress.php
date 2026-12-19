<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Onboarding;

use App\Models\User;

interface OnboardingProgress
{
    /**
     * @return array{total: int, done: int, remaining: int, can_manage: bool}|null
     */
    public function summary(): ?array;

    public function claimFirstOffer(User $actor): bool;
}
