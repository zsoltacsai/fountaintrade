<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode as BrickRoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Money as BrickMoney;
use Brick\Money\SplitMode;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(
        public int $amount,
        public Currency $currency,
    ) {}

    public static function ofMinor(int $amount, Currency|string $currency): self
    {
        return new self($amount, self::resolveCurrency($currency));
    }

    public static function ofMajor(int|string $amount, Currency|string $currency, RoundingRule $rounding = RoundingRule::Unnecessary): self
    {
        $resolvedCurrency = self::resolveCurrency($currency);

        try {
            $decimal = BigDecimal::of((string) $amount);
            $brick = BrickMoney::of(
                amount: $decimal,
                currency: $resolvedCurrency->toBrickCurrency(),
                roundingMode: $rounding->toBrickRoundingMode(),
            );
        } catch (MathException $exception) {
            throw new InvalidArgumentException(sprintf('Invalid monetary amount [%s] for currency [%s].', (string) $amount, $resolvedCurrency->code), 0, $exception);
        }

        $money = self::fromBrickMoney($brick);

        return match ($rounding) {
            RoundingRule::Cash5, RoundingRule::Ending90 => $money->round($rounding),
            default => $money,
        };
    }

    public static function zero(Currency|string $currency): self
    {
        return new self(0, self::resolveCurrency($currency));
    }

    public static function sum(self $first, self ...$rest): self
    {
        $total = $first;

        foreach ($rest as $money) {
            $total = $total->plus($money);
        }

        return $total;
    }

    public static function min(self $first, self ...$rest): self
    {
        $lowest = $first;

        foreach ($rest as $money) {
            if ($money->lessThan($lowest)) {
                $lowest = $money;
            }
        }

        return $lowest;
    }

    public static function max(self $first, self ...$rest): self
    {
        $highest = $first;

        foreach ($rest as $money) {
            if ($money->greaterThan($highest)) {
                $highest = $money;
            }
        }

        return $highest;
    }

    public function minorAmount(): int
    {
        return $this->amount;
    }

    public function currencyCode(): string
    {
        return $this->currency->code;
    }

    public function majorAmount(): string
    {
        return BigDecimal::ofUnscaledValue($this->amount, $this->currency->fractionDigits)->__toString();
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        if ($other->amount > 0 ? $this->amount > PHP_INT_MAX - $other->amount : $this->amount < PHP_INT_MIN - $other->amount) {
            throw self::overflow();
        }

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        if ($other->amount > 0 ? $this->amount < PHP_INT_MIN + $other->amount : $this->amount > PHP_INT_MAX + $other->amount) {
            throw self::overflow();
        }

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function multipliedBy(int|string $multiplier, RoundingRule $rounding = RoundingRule::HalfUp): self
    {
        try {
            $brick = $this->toBrickMoney()->multipliedBy(
                that: (string) $multiplier,
                roundingMode: $rounding->toBrickRoundingMode(),
            );
        } catch (MathException $exception) {
            throw new InvalidArgumentException(sprintf('Invalid multiplier [%s].', (string) $multiplier), 0, $exception);
        }

        $money = self::fromBrickMoney($brick);

        return match ($rounding) {
            RoundingRule::Cash5, RoundingRule::Ending90 => $money->round($rounding),
            default => $money,
        };
    }

    public function dividedBy(int|string $divisor, RoundingRule $rounding = RoundingRule::HalfUp): self
    {
        try {
            $brick = $this->toBrickMoney()->dividedBy(
                that: (string) $divisor,
                roundingMode: $rounding->toBrickRoundingMode(),
            );
        } catch (MathException $exception) {
            throw new InvalidArgumentException(sprintf('Invalid divisor [%s].', (string) $divisor), 0, $exception);
        }

        $money = self::fromBrickMoney($brick);

        return match ($rounding) {
            RoundingRule::Cash5, RoundingRule::Ending90 => $money->round($rounding),
            default => $money,
        };
    }

    public function percentage(int $basisPoints, RoundingRule $rounding = RoundingRule::HalfUp): self
    {
        $rounded = BigRational::of($this->amount)
            ->multipliedBy($basisPoints)
            ->dividedBy(10000)
            ->toScale(0, $rounding->toBrickRoundingMode())
            ->toInt();

        $money = new self($rounded, $this->currency);

        return match ($rounding) {
            RoundingRule::Cash5, RoundingRule::Ending90 => $money->round($rounding),
            default => $money,
        };
    }

    public function round(RoundingRule $rule): self
    {
        return match ($rule) {
            RoundingRule::Cash5 => new self($this->roundToMultiple($this->amount, 5, BrickRoundingMode::HalfUp), $this->currency),
            RoundingRule::Ending90 => new self($this->roundToEnding90($this->amount), $this->currency),
            default => $this,
        };
    }

    /**
     * @param  array<int>  $ratios
     * @return list<self>
     */
    public function allocate(array $ratios): array
    {
        if ($ratios === []) {
            throw new InvalidArgumentException('Allocation ratios cannot be empty.');
        }

        $allocated = $this->toBrickMoney()->allocate(array_values($ratios), AllocationMode::FloorToLargestRemainder);

        return array_map(
            static fn (BrickMoney $part): self => self::fromBrickMoney($part),
            $allocated,
        );
    }

    /**
     * @return list<self>
     */
    public function split(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('Money must be split into at least 1 part.');
        }

        return array_map(
            static fn (BrickMoney $part): self => self::fromBrickMoney($part),
            $this->toBrickMoney()->split($parts, SplitMode::ToFirst),
        );
    }

    public function abs(): self
    {
        return new self(abs($this->amount), $this->currency);
    }

    public function negated(): self
    {
        return new self(-$this->amount, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount <=> $other->amount;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amount === $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->compareTo($other) >= 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->compareTo($other) <= 0;
    }

    public function format(string $locale = 'hu'): string
    {
        return $this->toBrickMoney()->formatToLocale($locale);
    }

    public function toBrickMoney(): BrickMoney
    {
        return BrickMoney::ofMinor($this->amount, $this->currency->toBrickCurrency());
    }

    public static function fromBrickMoney(BrickMoney $money): self
    {
        return new self(
            amount: $money->getMinorAmount()->toInt(),
            currency: Currency::of($money->getCurrency()->getCurrencyCode()),
        );
    }

    /**
     * @return array{amount: int, currency: string, fractionDigits: non-negative-int}
     */
    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency->code,
            'fractionDigits' => $this->currency->fractionDigits,
        ];
    }

    public function __toString(): string
    {
        return sprintf('%s %s', $this->currency->code, $this->majorAmount());
    }

    private static function overflow(): InvalidArgumentException
    {
        return new InvalidArgumentException('The monetary amount exceeds the supported range of 64-bit minor units.');
    }

    private static function resolveCurrency(Currency|string $currency): Currency
    {
        return $currency instanceof Currency ? $currency : Currency::of($currency);
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }

    private function roundToMultiple(int $value, int $step, BrickRoundingMode $mode): int
    {
        return BigRational::of($value)
            ->dividedBy($step)
            ->toScale(0, $mode)
            ->multipliedBy($step)
            ->toInt();
    }

    private function roundToEnding90(int $value): int
    {
        if ($value === 0) {
            return 0;
        }

        if ($value < 0) {
            return -$this->roundToEnding90(-$value);
        }

        $rounded = $this->roundToMultiple($value + 10, 100, BrickRoundingMode::HalfUp) - 10;

        return max(90, $rounded);
    }
}
