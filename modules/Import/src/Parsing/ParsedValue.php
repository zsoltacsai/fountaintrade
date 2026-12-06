<?php

declare(strict_types=1);

namespace FountainTrade\Import\Parsing;

final readonly class ParsedValue
{
    private function __construct(
        public string|int|bool|null $value,
        public bool $valid,
    ) {}

    public static function of(string|int|bool|null $value): self
    {
        return new self($value, true);
    }

    public static function invalid(): self
    {
        return new self(null, false);
    }
}
