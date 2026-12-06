<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

final readonly class ParsedQuantity
{
    private function __construct(
        public ?int $millis,
        public ?string $error,
        public bool $separatorAmbiguous = false,
    ) {}

    public static function of(int $millis, bool $separatorAmbiguous = false): self
    {
        return new self($millis, null, $separatorAmbiguous);
    }

    public static function failed(string $error): self
    {
        return new self(null, $error);
    }
}
