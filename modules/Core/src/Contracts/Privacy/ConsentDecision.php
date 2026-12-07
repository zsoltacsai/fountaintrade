<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

final readonly class ConsentDecision
{
    /**
     * @param  array<string, bool>  $categories
     */
    public function __construct(
        public array $categories,
        public ?string $policyVersion,
        public ?CarbonImmutable $decidedAt,
        public bool $globalPrivacyControl,
    ) {}

    public function decided(): bool
    {
        return $this->decidedAt !== null;
    }

    public function allows(ConsentCategory $category): bool
    {
        return $category === ConsentCategory::Necessary || ($this->categories[$category->value] ?? false);
    }
}
