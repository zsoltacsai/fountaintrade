<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use JsonSerializable;
use LogicException;
use SensitiveParameter;

final readonly class NavTechnicalUserCredentials implements JsonSerializable
{
    public const array FIELDS = ['login', 'password', 'tax_number', 'signing_key', 'exchange_key'];

    /**
     * @param  array<string, string>  $values
     */
    public function __construct(#[SensitiveParameter] private array $values) {}

    public function secret(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function configured(): bool
    {
        foreach (self::FIELDS as $name) {
            if (($this->values[$name] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{configured: bool}
     */
    public function jsonSerialize(): array
    {
        return ['configured' => $this->configured()];
    }

    public function __debugInfo(): array
    {
        return ['configured' => $this->configured()];
    }

    public function __serialize(): array
    {
        throw new LogicException('NAV technical user credentials cannot be serialized.');
    }
}
