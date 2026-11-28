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

    public function formatCurrency(Money $money, ?string $locale = null): string
    {
        $intlLocale = $this->resolveIntlLocale($locale);
        $formatter = new NumberFormatter($intlLocale, NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $money->currency->fractionDigits);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $money->currency->fractionDigits);

        $formatted = $formatter->formatCurrency((float) $money->majorAmount(), $money->currency->code);

        if ($formatted === false) {
            throw new RuntimeException(sprintf('Unable to format currency [%s] for locale [%s].', $money->currency->code, $intlLocale));
        }

        return $formatted;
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
