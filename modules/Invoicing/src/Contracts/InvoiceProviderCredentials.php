<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use JsonSerializable;
use LogicException;
use SensitiveParameter;

final readonly class InvoiceProviderCredentials implements JsonSerializable
{
    /**
     * @param  array<string, string>  $values
     */
    public function __construct(
        public string $providerCode,
        #[SensitiveParameter] private array $values,
    ) {}

    public function secret(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function configured(): bool
    {
        return $this->values !== [];
    }

    /**
     * @return array{provider_code: string, configured: bool}
     */
    public function jsonSerialize(): array
    {
        return ['provider_code' => $this->providerCode, 'configured' => $this->configured()];
    }

    public function __debugInfo(): array
    {
        return ['providerCode' => $this->providerCode, 'configured' => $this->configured()];
    }

    public function __serialize(): array
    {
        throw new LogicException('Invoice provider credentials cannot be serialized.');
    }
}
