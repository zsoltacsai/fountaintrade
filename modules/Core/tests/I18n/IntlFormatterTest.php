<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n;

use FountainTrade\Core\Contracts\I18n\IntlDateStyle;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\I18n\UnsupportedLocale;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Support\Facades\App;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class IntlFormatterTest extends TestCase
{
    public function test_number_formatting_for_hu_and_en(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $en = $formatter->formatNumber(1234.56, 'en', 2, 2);
        $hu = $formatter->formatNumber(1234.56, 'hu', 2, 2);

        $this->assertSame('1,234.56', $en);
        $this->assertSame("1\u{00A0}234,56", $hu);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function quantityCases(): array
    {
        return [
            'whole with zero fraction' => ['5.000', '5', '5'],
            'plain integer' => ['5', '5', '5'],
            'trailing zero fraction' => ['5.100', '5,1', '5.1'],
            'three decimals' => ['2.125', '2,125', '2.125'],
            'thousand with fraction' => ['1000.5', "1\u{00A0}000,5", '1,000.5'],
            'large grouped' => ['12345.000', "12\u{00A0}345", '12,345'],
            'large with fraction beyond float precision' => ['123456789012.345', "123\u{00A0}456\u{00A0}789\u{00A0}012,345", '123,456,789,012.345'],
            'many significant digits are not rounded' => ['9007199254740993.1234567', "9\u{00A0}007\u{00A0}199\u{00A0}254\u{00A0}740\u{00A0}993,1234567", '9,007,199,254,740,993.1234567'],
            'negative' => ['-3.500', '-3,5', '-3.5'],
            'negative large' => ['-1234567.250', "-1\u{00A0}234\u{00A0}567,25", '-1,234,567.25'],
            'zero' => ['0', '0', '0'],
            'zero with fraction' => ['0.000', '0', '0'],
            'negative zero' => ['-0.000', '0', '0'],
            'smallest step' => ['0.001', '0,001', '0.001'],
            'tiny value keeps its digits' => ['0.0004', '0,0004', '0.0004'],
            'leading zeros' => ['007.50', '7,5', '7.5'],
            'explicit plus' => ['+4.0', '4', '4'],
        ];
    }

    #[DataProvider('quantityCases')]
    public function test_quantity_is_formatted_from_the_decimal_text_without_rounding(string $input, string $hu, string $en): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $this->assertSame($hu, $formatter->formatQuantity($input, 'hu'));
        $this->assertSame($en, $formatter->formatQuantity($input, 'en'));
    }

    /**
     * @return array<string, array{0: float, 1: string, 2: string}>
     */
    public static function quantityFloatCases(): array
    {
        return [
            'tiny float' => [0.0000000000004, '0,0000000000004', '0.0000000000004'],
            'simple float' => [1.5, '1,5', '1.5'],
            'exponent float' => [1e-7, '0,0000001', '0.0000001'],
            'negative tiny float' => [-2.5e-9, '-0,0000000025', '-0.0000000025'],
            'huge float' => [1e25, "10\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000", '10,000,000,000,000,000,000,000,000'],
            'grouped float' => [123456.789, "123\u{00A0}456,789", '123,456.789'],
        ];
    }

    #[DataProvider('quantityFloatCases')]
    public function test_a_float_quantity_is_expanded_from_its_shortest_exact_form_without_rounding(float $input, string $hu, string $en): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $this->assertSame($hu, $formatter->formatQuantity($input, 'hu'));
        $this->assertSame($en, $formatter->formatQuantity($input, 'en'));
    }

    public function test_quantity_accepts_integers_and_rejects_non_decimal_text(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $this->assertSame('7', $formatter->formatQuantity(7, 'en'));

        $this->expectException(InvalidArgumentException::class);
        $formatter->formatQuantity('abc', 'en');
    }

    public function test_currency_formatting_for_huf_and_eur_in_hu_and_en(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $huf = Money::ofMinor(1990, 'HUF');
        $eur = Money::ofMinor(1390, 'EUR');

        $hufHu = $formatter->formatCurrency($huf, 'hu');
        $hufEn = $formatter->formatCurrency($huf, 'en');
        $eurHu = $formatter->formatCurrency($eur, 'hu');
        $eurEn = $formatter->formatCurrency($eur, 'en');

        $this->assertSame("1\u{00A0}990\u{00A0}Ft", $hufHu);
        $this->assertSame("HUF\u{00A0}1,990", $hufEn);
        $this->assertSame("13,90\u{00A0}EUR", $eurHu);
        $this->assertSame('€13.90', $eurEn);

        $this->assertSame($hufHu, $formatter->formatCurrencyMinor(1990, 'HUF', 'hu'));
        $this->assertSame($eurEn, $formatter->formatCurrencyMinor(1390, 'EUR', 'en'));
    }

    public function test_currency_formatting_is_exact_above_float_precision(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);
        $aboveFloatPrecision = 2 ** 53 + 1;

        $this->assertNotSame($aboveFloatPrecision, (int) (float) $aboveFloatPrecision);

        $this->assertSame(
            "9\u{00A0}007\u{00A0}199\u{00A0}254\u{00A0}740\u{00A0}993\u{00A0}Ft",
            $formatter->formatCurrency(Money::ofMinor($aboveFloatPrecision, 'HUF'), 'hu'),
        );
        $this->assertSame(
            '€90,071,992,547,409.93',
            $formatter->formatCurrency(Money::ofMinor($aboveFloatPrecision, 'EUR'), 'en'),
        );
        $this->assertSame(
            "90\u{00A0}071\u{00A0}992\u{00A0}547\u{00A0}409,93\u{00A0}EUR",
            $formatter->formatCurrency(Money::ofMinor($aboveFloatPrecision, 'EUR'), 'hu'),
        );
    }

    public function test_negative_and_sub_unit_amounts_keep_sign_and_fraction(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $this->assertSame('-€0.05', $formatter->formatCurrency(Money::ofMinor(-5, 'EUR'), 'en'));
        $this->assertSame('-€12.30', $formatter->formatCurrency(Money::ofMinor(-1230, 'EUR'), 'en'));
        $this->assertSame('€0.07', $formatter->formatCurrency(Money::ofMinor(7, 'EUR'), 'en'));
        $this->assertSame("-1\u{00A0}990\u{00A0}Ft", $formatter->formatCurrency(Money::ofMinor(-1990, 'HUF'), 'hu'));
    }

    public function test_date_and_datetime_formatting_for_hu_and_en(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $dateHu = $formatter->formatDate('2026-11-28T14:30:00Z', 'hu', 'Europe/Budapest', IntlDateStyle::Medium);
        $dateEn = $formatter->formatDate('2026-11-28T14:30:00Z', 'en', 'Europe/Budapest', IntlDateStyle::Medium);

        $this->assertStringContainsString('2026', $dateHu);
        $this->assertStringContainsString('nov', mb_strtolower($dateHu));
        $this->assertSame('Nov 28, 2026', $dateEn);

        $dateTimeHu = $formatter->formatDateTime('2026-11-28T14:30:00Z', 'hu', 'Europe/Budapest');
        $dateTimeEn = $formatter->formatDateTime('2026-11-28T14:30:00Z', 'en', 'Europe/Budapest');

        $this->assertStringContainsString('15:30', $dateTimeHu);
        $this->assertStringContainsString('3:30', $dateTimeEn);
    }

    public function test_uses_active_app_locale_by_default(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        App::setLocale('hu');
        $this->assertSame("1\u{00A0}234,50", $formatter->formatNumber(1234.5, minFractionDigits: 2, maxFractionDigits: 2));

        App::setLocale('en');
        $this->assertSame('1,234.50', $formatter->formatNumber(1234.5, minFractionDigits: 2, maxFractionDigits: 2));
    }

    public function test_unsupported_locale_throws_exception(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);

        $this->expectException(UnsupportedLocale::class);
        $formatter->formatNumber(100, 'fr');
    }
}
