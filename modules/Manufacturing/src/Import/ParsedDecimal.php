<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

final readonly class ParsedDecimal
{
    private function __construct(public ?int $scaled, public ?string $error) {}

    public static function of(int $scaled): self
    {
        return new self($scaled, null);
    }

    public static function failed(string $error): self
    {
        return new self(null, $error);
    }
}
