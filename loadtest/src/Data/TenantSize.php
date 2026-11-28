<?php

declare(strict_types=1);

namespace LoadTest\Data;

enum TenantSize: string
{
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';

    public static function forTenant(int $tenantId): self
    {
        $position = ($tenantId - 1) % 20;

        return match (true) {
            $position === 0 => self::Large,
            $position <= 5 => self::Medium,
            default => self::Small,
        };
    }

    public function productCount(): int
    {
        return match ($this) {
            self::Small => 500,
            self::Medium => 5000,
            self::Large => 50000,
        };
    }

    public function salesPerDay(): int
    {
        return match ($this) {
            self::Small => 20,
            self::Medium => 200,
            self::Large => 2000,
        };
    }

    public function registers(): int
    {
        return match ($this) {
            self::Small => 1,
            self::Medium => 2,
            self::Large => 4,
        };
    }
}
