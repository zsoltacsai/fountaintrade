<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;

final class FakeOnboardingStep implements OnboardingStep
{
    /** @var list<array<string, mixed>> */
    public array $applied = [];

    public function __construct(
        private readonly string $key = 'fake',
        private readonly ?string $feature = null,
        private readonly string $permission = 'core.settings.manage',
        private readonly bool $relevant = true,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function order(): int
    {
        return 5;
    }

    public function title(): string
    {
        return 'Fake step';
    }

    public function description(): string
    {
        return 'A step used by the tests.';
    }

    public function permission(): string
    {
        return $this->permission;
    }

    public function module(): ?string
    {
        return null;
    }

    public function feature(): ?string
    {
        return $this->feature;
    }

    public function settingsRoute(): ?string
    {
        return null;
    }

    public function isRelevant(): bool
    {
        return $this->relevant;
    }

    public function current(): array
    {
        return [];
    }

    public function options(): array
    {
        return [];
    }

    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:20']];
    }

    public function apply(User $actor, array $input): void
    {
        $this->applied[] = $input;
    }
}
