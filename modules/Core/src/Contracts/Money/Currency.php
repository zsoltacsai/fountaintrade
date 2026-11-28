<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Money;

use Brick\Money\Currency as BrickCurrency;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\IsoCurrencyProvider;
use JsonSerializable;
use Stringable;

final readonly class Currency implements JsonSerializable, Stringable
{
    /** @var array<string, non-negative-int> */
    private const array FRACTION_DIGIT_OVERRIDES = [
        'HUF' => 0,
    ];

    /**
     * @param  non-empty-string  $code
     * @param  int<0, max>|null  $numericCode
     * @param  non-empty-string  $name
     * @param  non-negative-int  $fractionDigits
     */
    private function __construct(
        public string $code,
        public ?int $numericCode,
        public string $name,
        public int $fractionDigits,
    ) {}

    public static function of(string $code): self
    {
        $normalized = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $normalized) !== 1) {
            throw UnknownCurrency::code($code);
        }

        try {
            $iso = IsoCurrencyProvider::getInstance()->getCurrency($normalized);
        } catch (UnknownCurrencyException) {
            throw UnknownCurrency::code($code);
        }

        $fractionDigits = self::FRACTION_DIGIT_OVERRIDES[$normalized] ?? $iso->getDefaultFractionDigits();

        return new self(
            code: $iso->getCurrencyCode(),
            numericCode: $iso->getNumericCode(),
            name: $iso->getName(),
            fractionDigits: max(0, $fractionDigits),
        );
    }

    public function isZeroDecimal(): bool
    {
        return $this->fractionDigits === 0;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function toBrickCurrency(): BrickCurrency
    {
        $iso = IsoCurrencyProvider::getInstance()->getCurrency($this->code);

        return new BrickCurrency(
            currencyCode: $this->code,
            numericCode: $this->numericCode,
            name: $this->name,
            defaultFractionDigits: $this->fractionDigits,
            currencyType: $iso->getCurrencyType(),
        );
    }

    public function jsonSerialize(): string
    {
        return $this->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
