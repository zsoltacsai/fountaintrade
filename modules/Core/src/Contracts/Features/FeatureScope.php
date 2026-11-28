<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

use InvalidArgumentException;

final readonly class FeatureScope
{
    private function __construct(
        public FeatureScopeType $type,
        public string $id,
    ) {}

    public static function platform(): self
    {
        return new self(FeatureScopeType::Platform, '');
    }

    public static function tenant(int|string $tenantId): self
    {
        return new self(FeatureScopeType::Tenant, self::identifier($tenantId));
    }

    public static function user(int|string $userId): self
    {
        return new self(FeatureScopeType::User, self::identifier($userId));
    }

    public static function of(FeatureScopeType $type, string $id): self
    {
        return match ($type) {
            FeatureScopeType::Platform => self::platform(),
            FeatureScopeType::Tenant => self::tenant($id),
            FeatureScopeType::User => self::user($id),
        };
    }

    public function key(): string
    {
        return $this->type === FeatureScopeType::Platform ? $this->type->value : $this->type->value.':'.$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }

    private static function identifier(int|string $id): string
    {
        $id = (string) $id;

        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1) {
            throw new InvalidArgumentException('A feature scope identifier must be 1-64 characters of letters, digits, "_" or "-".');
        }

        return $id;
    }
}
