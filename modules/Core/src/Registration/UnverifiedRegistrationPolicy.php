<?php

declare(strict_types=1);

namespace FountainTrade\Core\Registration;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class UnverifiedRegistrationPolicy
{
    public const int DEFAULT_TTL_HOURS = 12;

    public function __construct(private ConfigRepository $config) {}

    public function ttlHours(): int
    {
        $value = $this->config->get('core_tenancy.registration.unverified_ttl_hours', self::DEFAULT_TTL_HOURS);

        return is_numeric($value) ? max(0, (int) $value) : self::DEFAULT_TTL_HOURS;
    }

    public function enabled(): bool
    {
        return $this->ttlHours() > 0;
    }

    public function expiresAt(CarbonImmutable $registeredAt): ?CarbonImmutable
    {
        return $this->enabled() ? $registeredAt->addHours($this->ttlHours()) : null;
    }
}
