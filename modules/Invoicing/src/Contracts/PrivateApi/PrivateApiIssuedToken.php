<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use LogicException;

final readonly class PrivateApiIssuedToken
{
    public function __construct(
        public PrivateApiTokenData $token,
        private string $rawToken,
    ) {}

    public function reveal(): string
    {
        return $this->rawToken;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['token' => $this->token, 'rawToken' => '[masked]'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('An issued token must not be serialized.');
    }
}
