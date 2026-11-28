<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use FountainTrade\Core\Contracts\Money\Money;
use InvalidArgumentException;

final readonly class VatCountryLineInput
{
    private function __construct(
        public bool $isGross,
        public Money $unitPrice,
        public string $quantity,
        public string $rateCode,
    ) {}

    public static function fromNet(Money $unitNet, string $rateCode, int|string $quantity = 1): self
    {
        self::assertValid($rateCode, $quantity);

        return new self(
            isGross: false,
            unitPrice: $unitNet,
            quantity: (string) $quantity,
            rateCode: $rateCode,
        );
    }

    public static function fromGross(Money $unitGross, string $rateCode, int|string $quantity = 1): self
    {
        self::assertValid($rateCode, $quantity);

        return new self(
            isGross: true,
            unitPrice: $unitGross,
            quantity: (string) $quantity,
            rateCode: $rateCode,
        );
    }

    private static function assertValid(string $rateCode, int|string $quantity): void
    {
        if (trim($rateCode) === '') {
            throw new InvalidArgumentException('VAT rate code cannot be empty.');
        }

        if (! is_numeric((string) $quantity)) {
            throw new InvalidArgumentException(sprintf('Invalid line quantity [%s].', (string) $quantity));
        }
    }
}
