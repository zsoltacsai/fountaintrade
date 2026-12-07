<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class ConsentChoice
{
    /**
     * @param  array<string, bool>  $categories
     */
    public function __construct(
        public array $categories,
        public string $policyVersion,
        public string $source = 'banner',
        public ?string $visitorId = null,
        public bool $globalPrivacyControl = false,
    ) {}

    public function allows(ConsentCategory $category): bool
    {
        return $this->categories[$category->value] ?? false;
    }
}
