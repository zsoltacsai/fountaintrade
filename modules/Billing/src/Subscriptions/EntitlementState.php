<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

final readonly class EntitlementState
{
    /**
     * @param  list<string>  $addons
     */
    public function __construct(
        public string $planSlug,
        public array $addons,
    ) {}

    /**
     * @param  list<string>  $addons
     */
    public static function of(string $planSlug, array $addons): self
    {
        $normalized = array_values(array_unique($addons));
        sort($normalized);

        return new self($planSlug, $normalized);
    }

    public function equals(self $other): bool
    {
        return $this->planSlug === $other->planSlug && $this->addons === $other->addons;
    }
}
