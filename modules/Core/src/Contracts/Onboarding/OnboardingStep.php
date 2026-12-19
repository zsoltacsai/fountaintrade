<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Onboarding;

use App\Models\User;

interface OnboardingStep
{
    public const string TAG = 'core.onboarding.steps';

    public function key(): string;

    public function order(): int;

    public function title(): string;

    public function description(): string;

    public function permission(): string;

    public function module(): ?string;

    public function feature(): ?string;

    public function settingsRoute(): ?string;

    public function isRelevant(): bool;

    /**
     * @return array<string, mixed>
     */
    public function current(): array;

    /**
     * @return array<string, mixed>
     */
    public function options(): array;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * @param  array<string, mixed>  $input
     */
    public function apply(User $actor, array $input): void;
}
