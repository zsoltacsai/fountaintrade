<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use FountainTrade\Core\Contracts\Money\Money;
use InvalidArgumentException;

final readonly class VatLineInput
{
    private function __construct(
        public bool $isGross,
        public Money $unitPrice,
        public string $quantity,
        public int $rateBasisPoints,
        public ?string $rateCode = null,
    ) {}

    public static function fromNet(Money $unitNet, int $rateBasisPoints, int|string $quantity = 1, ?string $rateCode = null): self
    {
        self::assertValid($rateBasisPoints, $quantity);

        return new self(
            isGross: false,
            unitPrice: $unitNet,
            quantity: (string) $quantity,
            rateBasisPoints: $rateBasisPoints,
            rateCode: $rateCode,
        );
    }

    public static function fromGross(Money $unitGross, int $rateBasisPoints, int|string $quantity = 1, ?string $rateCode = null): self
    {
        self::assertValid($rateBasisPoints, $quantity);

        return new self(
            isGross: true,
            unitPrice: $unitGross,
            quantity: (string) $quantity,
            rateBasisPoints: $rateBasisPoints,
            rateCode: $rateCode,
        );
    }

    private static function assertValid(int $rateBasisPoints, int|string $quantity): void
    {
        if ($rateBasisPoints < 0) {
            throw new InvalidArgumentException('VAT rate basis points cannot be negative.');
        }

        if (! is_numeric((string) $quantity)) {
            throw new InvalidArgumentException(sprintf('Invalid line quantity [%s].', (string) $quantity));
        }
    }
}
