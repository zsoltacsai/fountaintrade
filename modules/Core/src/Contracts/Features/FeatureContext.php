<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

final readonly class FeatureContext
{
    public ?string $tenantId;

    public ?string $userId;

    public function __construct(int|string|null $tenantId = null, int|string|null $userId = null)
    {
        $this->tenantId = $tenantId === null ? null : (string) $tenantId;
        $this->userId = $userId === null ? null : (string) $userId;
    }

    public static function platform(): self
    {
        return new self;
    }

    /**
     * @return list<FeatureScope>
     */
    public function scopes(): array
    {
        return array_values(array_filter([
            $this->userId === null ? null : FeatureScope::user($this->userId),
            $this->tenantId === null ? null : FeatureScope::tenant($this->tenantId),
            FeatureScope::platform(),
        ]));
    }

    public function key(): string
    {
        return implode('|', array_map(static fn (FeatureScope $scope): string => $scope->key(), $this->scopes()));
    }
}
