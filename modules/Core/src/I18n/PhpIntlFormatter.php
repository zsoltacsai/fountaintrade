<?php

declare(strict_types=1);

namespace FountainTrade\Core\I18n;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use FountainTrade\Core\Contracts\I18n\IntlDateStyle;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use IntlDateFormatter;
use InvalidArgumentException;
use NumberFormatter;
use RuntimeException;

final readonly class PhpIntlFormatter implements IntlFormatter
{
    public function __construct(
        private LocaleRegistry $locales,
    ) {}

    public function formatNumber(
        int|float|string $value,
        ?string $locale = null,
        ?int $minFractionDigits = null,
        ?int $maxFractionDigits = null,
    ): string {
        $intlLocale = $this->resolveIntlLocale($locale);
        $formatter = new NumberFormatter($intlLocale, NumberFormatter::DECIMAL);

        if ($minFractionDigits !== null) {
            $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, max(0, $minFractionDigits));
        }

        if ($maxFractionDigits !== null) {
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, max(0, $maxFractionDigits));
        }

        $numeric = $this->toNumeric($value);
        $formatted = $formatter->format($numeric);

        if ($formatted === false) {
            throw new RuntimeException(sprintf('Unable to format number for locale [%s].', $intlLocale));
        }

        return $formatted;
    }

    public function formatQuantity(int|float|string $value, ?string $locale = null): string
    {
        $text = match (true) {
            is_int($value) => (string) $value,
            is_float($value) => $this->plainDecimal($value),
            default => trim($value),
        };

        if (preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', $text, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Value [%s] is not a decimal quantity.', $text));
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($matches[3] ?? '', '0');
        $negative = $matches[1] === '-' && ($whole !== '0' || $fraction !== '');

        $formatter = new NumberFormatter($this->resolveIntlLocale($locale), NumberFormatter::DECIMAL);
        $group = $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL);
        $decimal = $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
        $minus = $formatter->getSymbol(NumberFormatter::MINUS_SIGN_SYMBOL);

        $grouped = implode($group, array_reverse(array_map('strrev', str_split(strrev($whole), 3))));

        return ($negative ? $minus : '').$grouped.($fraction === '' ? '' : $decimal.$fraction);
    }

    public function formatCurrency(Money $money, ?string $locale = null): string
    {
        $intlLocale = $this->resolveIntlLocale($locale);
        $code = $money->currency->code;
        $digits = $money->currency->fractionDigits;

        $formatter = new NumberFormatter($intlLocale, NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $code);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $digits);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $digits);

        $minor = $money->minorAmount();
        $divisor = 10 ** $digits;
        $whole = intdiv($minor, $divisor);
        $isNegativeBelowOne = $whole === 0 && $minor < 0;

        $formatted = $formatter->format($isNegativeBelowOne ? -1 : $whole, NumberFormatter::TYPE_INT64);

        if ($formatted === false) {
            throw new RuntimeException(sprintf('Unable to format currency [%s] for locale [%s].', $code, $intlLocale));
        }

        if ($digits === 0) {
            return $formatted;
        }

        $separator = $formatter->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
        $zeroFraction = $separator.str_repeat('0', $digits);
        $position = strrpos($formatted, $zeroFraction);

        if ($position === false) {
            throw new RuntimeException(sprintf('Unable to format currency [%s] for locale [%s].', $code, $intlLocale));
        }

        $fraction = str_pad((string) abs($minor % $divisor), $digits, '0', STR_PAD_LEFT);
        $start = $isNegativeBelowOne ? $position - 1 : $position;
        $replacement = ($isNegativeBelowOne ? '0' : '').$separator.$fraction;

        return substr_replace($formatted, $replacement, $start, strlen($zeroFraction) + ($position - $start));
    }

    public function formatCurrencyMinor(int $minorAmount, Currency|string $currency, ?string $locale = null): string
    {
        return $this->formatCurrency(Money::ofMinor($minorAmount, $currency), $locale);
    }

    public function formatDate(
        DateTimeInterface|string $date,
        ?string $locale = null,
        ?string $timezone = null,
        IntlDateStyle $dateStyle = IntlDateStyle::Medium,
    ): string {
        return $this->formatDateTime($date, $locale, $timezone, $dateStyle, IntlDateStyle::None);
    }

    public function formatDateTime(
        DateTimeInterface|string $dateTime,
        ?string $locale = null,
        ?string $timezone = null,
        IntlDateStyle $dateStyle = IntlDateStyle::Medium,
        IntlDateStyle $timeStyle = IntlDateStyle::Short,
    ): string {
        $intlLocale = $this->resolveIntlLocale($locale);
        $resolvedTimezone = $this->resolveTimezone($timezone);
        $instant = $this->toDateTime($dateTime, $resolvedTimezone);

        $formatter = new IntlDateFormatter(
            $intlLocale,
            $dateStyle->toIntlConstant(),
            $timeStyle->toIntlConstant(),
            $resolvedTimezone,
        );

        $formatted = $formatter->format($instant);

        if ($formatted === false) {
            throw new RuntimeException(sprintf('Unable to format date for locale [%s].', $intlLocale));
        }

        return $formatted;
    }

    private function plainDecimal(float $value): string
    {
        if (! is_finite($value)) {
            throw new InvalidArgumentException('A quantity must be a finite number.');
        }

        $shortest = (string) json_encode($value);

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $shortest, $parts) !== 1) {
            throw new InvalidArgumentException(sprintf('Value [%s] is not a decimal quantity.', $shortest));
        }

        $digits = $parts[2].($parts[3] ?? '');
        $point = strlen($parts[2]) + (int) ($parts[4] ?? 0);

        if ($point <= 0) {
            return $parts[1].'0.'.str_repeat('0', -$point).$digits;
        }

        if ($point >= strlen($digits)) {
            return $parts[1].$digits.str_repeat('0', $point - strlen($digits));
        }

        return $parts[1].substr($digits, 0, $point).'.'.substr($digits, $point);
    }

    private function resolveIntlLocale(?string $locale): string
    {
        $target = $locale ?? app()->getLocale();

        return $this->locales->get($target)->intlLocale;
    }

    private function resolveTimezone(?string $timezone): string
    {
        if ($timezone !== null && trim($timezone) !== '') {
            return $timezone;
        }

        $configured = config('app.timezone', 'UTC');

        return is_string($configured) && $configured !== '' ? $configured : 'UTC';
    }

    private function toNumeric(int|float|string $value): int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || ! is_numeric($trimmed)) {
            throw new InvalidArgumentException(sprintf('Value [%s] is not numeric.', $value));
        }

        if (preg_match('/^-?\d+$/', $trimmed) === 1) {
            return (int) $trimmed;
        }

        return (float) $trimmed;
    }

    private function toDateTime(DateTimeInterface|string $value, string $timezone): DateTimeInterface
    {
        $tz = new DateTimeZone($timezone);

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone($tz);
        }

        return CarbonImmutable::parse($value, $tz)->setTimezone($tz);
    }
}
