<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use JsonSerializable;
use LogicException;
use SensitiveParameter;

final readonly class NavExchangeToken implements JsonSerializable
{
    public function __construct(#[SensitiveParameter] private string $value) {}

    public function value(): string
    {
        return $this->value;
    }

    /**
     * @return array{present: true}
     */
    public function jsonSerialize(): array
    {
        return ['present' => true];
    }

    /**
     * @return array{present: true}
     */
    public function __debugInfo(): array
    {
        return ['present' => true];
    }

    public function __serialize(): array
    {
        throw new LogicException('The NAV exchange token cannot be serialized.');
    }
}
