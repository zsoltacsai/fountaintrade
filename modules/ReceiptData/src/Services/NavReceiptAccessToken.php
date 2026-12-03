<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use DateTimeImmutable;
use SensitiveParameter;

final readonly class NavReceiptAccessToken
{
    public function __construct(
        #[SensitiveParameter] private string $value,
        public DateTimeImmutable $expiresAt,
    ) {}

    public function authorizationHeader(): string
    {
        return 'Bearer '.$this->value;
    }

    public function __debugInfo(): array
    {
        return ['expiresAt' => $this->expiresAt];
    }

    public function __serialize(): array
    {
        throw new \LogicException('NAV receipt access tokens cannot be serialized.');
    }
}
