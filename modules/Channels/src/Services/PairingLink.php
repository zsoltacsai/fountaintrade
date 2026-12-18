<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class PairingLink
{
    public function __construct(#[SensitiveParameter] public string $url, public CarbonImmutable $expiresAt) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['url' => '[redacted]', 'expiresAt' => $this->expiresAt];
    }
}
