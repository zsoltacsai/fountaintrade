<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Vat;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\CurrencyMismatch;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatCountryLineInput;
use FountainTrade\Core\Contracts\Vat\VatLineInput;
use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatRoundingStrategy;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Models\Country;
use FountainTrade\Core\Models\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class VatCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_container_resolves_the_vat_contracts(): void
    {
        $this->assertInstanceOf(VatCalculator::class, $this->app->make(VatCalculator::class));
        $this->assertInstanceOf(VatRateResolver::class, $this->app->make(VatRateResolver::class));
    }

    public function test_seeded_vat_treatments_are_explicit_and_unknown_codes_stay_unclassified(): void
    {
        $this->seed(CountryVatSeeder::class);

        foreach ([
            ['HU', 'standard', 'standard'], ['HU', 'reduced_1', 'reduced'], ['HU', 'zero', 'zero_rated'],
            ['HU', 'aam', 'subject_exempt'], ['HU', 'tam', 'activity_exempt'], ['US', 'exempt', 'not_applicable'],
        ] as [$country, $code, $treatment]) {
            $this->assertSame($treatment, VatRate::query()->where('country_code', $country)->where('code', $code)->value('treatment'));
        }

        $this->assertSame('unclassified', VatRate::query()->create([
            'country_code' => 'HU', 'code' => 'unknown_test', 'name_hu' => 'Unknown', 'name_en' => 'Unknown',
            'rate_basis_points' => 0, 'treatment' => 'unclassified', 'valid_from' => '2026-01-01',
        ])->treatment);
    }

    public function test_vat_treatment_migration_backfills_known_codes_and_keeps_unknown_codes_unclassified(): void
    {
        $this->seed(CountryVatSeeder::class);
        DB::table('core_vat_rates')->delete();
        $migration = require database_path('../modules/Core/database/migrations/2026_12_02_160000_add_vat_treatment_to_core_vat_rates.php');
        $migration->down();
        DB::table('core_vat_rates')->insert([
            ['country_code' => 'HU', 'code' => 'standard', 'name_hu' => 'Standard', 'name_en' => 'Standard', 'rate_basis_points' => 2700, 'valid_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()],
            ['country_code' => 'HU', 'code' => 'legacy_unknown', 'name_hu' => 'Unknown', 'name_en' => 'Unknown', 'rate_basis_points' => 0, 'valid_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $migration->up();

        $this->assertSame('standard', DB::table('core_vat_rates')->where('code', 'standard')->value('treatment'));
        $this->assertSame('unclassified', DB::table('core_vat_rates')->where('code', 'legacy_unknown')->value('treatment'));
    }

    /**
     * @return iterable<string, array{string, int, int, int, int}>
     */
    public static function netToGrossCases(): iterable
    {
        yield 'HUF 27% exact' => ['HUF', 1000, 2700, 270, 1270];
        yield 'HUF 27% rounded up' => ['HUF', 10, 2700, 3, 13];
        yield 'HUF 27% rounded down' => ['HUF', 5, 2700, 1, 6];
        yield 'HUF 18% exact' => ['HUF', 1000, 1800, 180, 1180];
        yield 'HUF 5% exact' => ['HUF', 1000, 500, 50, 1050];
        yield 'HUF 0% exact' => ['HUF', 1000, 0, 0, 1000];
        yield 'EUR 27% exact' => ['EUR', 10000, 2700, 2700, 12700];
        yield 'EUR 18% exact' => ['EUR', 10000, 1800, 1800, 11800];
        yield 'EUR 5% exact' => ['EUR', 10000, 500, 500, 10500];
        yield 'EUR 5.5% FR' => ['EUR', 1000, 550, 55, 1055];
        yield 'EUR 0%' => ['EUR', 1390, 0, 0, 1390];
    }

    #[DataProvider('netToGrossCases')]
    public function test_net_to_gross_calculation(
        string $currency,
        int $netMinor,
        int $basisPoints,
        int $expectedVatMinor,
        int $expectedGrossMinor,
    ): void {
        $breakdown = $this->calculator()->fromNet(Money::ofMinor($netMinor, $currency), $basisPoints);

        $this->assertSame($netMinor, $breakdown->net->minorAmount());
        $this->assertSame($expectedVatMinor, $breakdown->vat->minorAmount());
        $this->assertSame($expectedGrossMinor, $breakdown->gross->minorAmount());
        $this->assertSame($basisPoints, $breakdown->rateBasisPoints);
        $this->assertSame($breakdown->gross->minorAmount(), $breakdown->net->plus($breakdown->vat)->minorAmount());
    }

    /**
     * @return iterable<string, array{string, int, int, int, int}>
     */
    public static function grossToNetCases(): iterable
    {
        yield 'HUF 27% 1270 -> 1000 + 270' => ['HUF', 1270, 2700, 1000, 270];
        yield 'HUF 27% 1000 -> 787 + 213' => ['HUF', 1000, 2700, 787, 213];
        yield 'HUF 18% 1180 -> 1000 + 180' => ['HUF', 1180, 1800, 1000, 180];
        yield 'HUF 5% 1050 -> 1000 + 50' => ['HUF', 1050, 500, 1000, 50];
        yield 'HUF 0% 1000 -> 1000 + 0' => ['HUF', 1000, 0, 1000, 0];
        yield 'EUR 27% 127.00 -> 100.00 + 27.00' => ['EUR', 12700, 2700, 10000, 2700];
        yield 'EUR 18% 11.80 -> 10.00 + 1.80' => ['EUR', 1180, 1800, 1000, 180];
        yield 'EUR 5% 10.50 -> 10.00 + 0.50' => ['EUR', 1050, 500, 1000, 50];
        yield 'EUR 0% 13.90 -> 13.90 + 0.00' => ['EUR', 1390, 0, 1390, 0];
        yield 'EUR 100% tie preserves net+vat=gross' => ['EUR', 1, 10000, 0, 1];
    }

    #[DataProvider('grossToNetCases')]
    public function test_gross_to_net_calculation(
        string $currency,
        int $grossMinor,
        int $basisPoints,
        int $expectedNetMinor,
        int $expectedVatMinor,
    ): void {
        $breakdown = $this->calculator()->fromGross(Money::ofMinor($grossMinor, $currency), $basisPoints);

        $this->assertSame($expectedNetMinor, $breakdown->net->minorAmount());
        $this->assertSame($expectedVatMinor, $breakdown->vat->minorAmount());
        $this->assertSame($grossMinor, $breakdown->gross->minorAmount());
        $this->assertSame($breakdown->gross->minorAmount(), $breakdown->net->plus($breakdown->vat)->minorAmount());
    }

    public function test_date_based_vat_rate_resolution_handles_valid_from_and_valid_to_transitions(): void
    {
        $this->app->make(CountryVatSeeder::class)->run();

        $calculator = $this->calculator();

        $oldHu = $calculator->fromNetForCountry(
            Money::ofMinor(1000, 'HUF'),
            'HU',
            'standard',
            CarbonImmutable::parse('2011-12-31'),
        );
        $this->assertSame(2500, $oldHu->rateBasisPoints);
        $this->assertSame(250, $oldHu->vat->minorAmount());
        $this->assertSame(1250, $oldHu->gross->minorAmount());

        $newHu = $calculator->fromNetForCountry(
            Money::ofMinor(1000, 'HUF'),
            'HU',
            'standard',
            CarbonImmutable::parse('2012-01-01'),
        );
        $this->assertSame(2700, $newHu->rateBasisPoints);
        $this->assertSame(270, $newHu->vat->minorAmount());
        $this->assertSame(1270, $newHu->gross->minorAmount());

        $sk2024 = $calculator->fromNetForCountry(
            Money::ofMinor(10000, 'EUR'),
            'SK',
            'standard',
            CarbonImmutable::parse('2024-12-31'),
        );
        $this->assertSame(2000, $sk2024->rateBasisPoints);
        $this->assertSame(2000, $sk2024->vat->minorAmount());

        $sk2025 = $calculator->fromNetForCountry(
            Money::ofMinor(10000, 'EUR'),
            'SK',
            'standard',
            CarbonImmutable::parse('2025-01-01'),
        );
        $this->assertSame(2300, $sk2025->rateBasisPoints);
        $this->assertSame(2300, $sk2025->vat->minorAmount());

        Country::query()->updateOrCreate(
            ['code' => 'XX'],
            [
                'name_hu' => 'Teszt',
                'name_en' => 'Test',
                'default_currency' => 'EUR',
                'default_locale' => 'en',
                'default_timezone' => 'UTC',
                'capability_level' => 'planned',
            ],
        );

        VatRate::query()->create([
            'country_code' => 'XX',
            'code' => 'standard',
            'name_hu' => 'Régi',
            'name_en' => 'Old',
            'rate_basis_points' => 1500,
            'valid_from' => '2026-01-01',
            'valid_to' => '2026-06-30',
        ]);
        VatRate::query()->create([
            'country_code' => 'XX',
            'code' => 'standard',
            'name_hu' => 'Új',
            'name_en' => 'New',
            'rate_basis_points' => 2100,
            'valid_from' => '2026-07-01',
            'valid_to' => null,
        ]);

        $this->assertSame(1500, $this->resolver()->resolve('XX', 'standard', CarbonImmutable::parse('2026-06-30'))->rateBasisPoints);
        $this->assertSame(2100, $this->resolver()->resolve('XX', 'standard', CarbonImmutable::parse('2026-07-01'))->rateBasisPoints);

        $this->expectException(VatRateNotFound::class);
        $this->resolver()->resolve('XX', 'standard', CarbonImmutable::parse('2025-12-31'));
    }

    public function test_per_line_versus_aggregate_rounding_on_multiple_lines(): void
    {
        $lines = array_fill(0, 10, VatLineInput::fromNet(Money::ofMinor(10, 'HUF'), 2700, 1, 'standard'));

        $perLine = $this->calculator()->summarize($lines, VatRoundingStrategy::PerLine);
        $this->assertSame(100, $perLine->totalNet->minorAmount());
        $this->assertSame(30, $perLine->totalVat->minorAmount());
        $this->assertSame(130, $perLine->totalGross->minorAmount());

        $aggregate = $this->calculator()->summarize($lines, VatRoundingStrategy::Aggregate);
        $this->assertSame(100, $aggregate->totalNet->minorAmount());
        $this->assertSame(27, $aggregate->totalVat->minorAmount());
        $this->assertSame(127, $aggregate->totalGross->minorAmount());
    }

    public function test_aggregate_rounding_of_three_five_forint_lines_at_27_percent_matches_the_per_rate_acceptance_case(): void
    {
        $lines = array_fill(0, 3, VatLineInput::fromNet(Money::ofMinor(5, 'HUF'), 2700, 1, 'standard'));

        $perLine = $this->calculator()->summarize($lines, VatRoundingStrategy::PerLine);
        $this->assertSame([15, 3, 18], [$perLine->totalNet->minorAmount(), $perLine->totalVat->minorAmount(), $perLine->totalGross->minorAmount()]);

        $aggregate = $this->calculator()->summarize($lines, VatRoundingStrategy::Aggregate);
        $this->assertSame([15, 4, 19], [$aggregate->totalNet->minorAmount(), $aggregate->totalVat->minorAmount(), $aggregate->totalGross->minorAmount()]);
    }

    public function test_multiple_lines_with_mixed_rates_and_country_resolution(): void
    {
        $this->app->make(CountryVatSeeder::class)->run();

        $summary = $this->calculator()->summarizeForCountry(
            lines: [
                VatCountryLineInput::fromNet(Money::ofMinor(1000, 'HUF'), 'standard', 2),
                VatCountryLineInput::fromNet(Money::ofMinor(1000, 'HUF'), 'reduced_1', '1.5'),
                VatCountryLineInput::fromNet(Money::ofMinor(2000, 'HUF'), 'reduced_2', 1),
                VatCountryLineInput::fromNet(Money::ofMinor(500, 'HUF'), 'aam', 1),
            ],
            countryCode: 'HU',
            date: CarbonImmutable::parse('2026-11-28'),
        );

        $this->assertCount(4, $summary->lines);
        $this->assertCount(4, $summary->byRate);
        $this->assertSame(6000, $summary->totalNet->minorAmount());
        $this->assertSame(540 + 270 + 100 + 0, $summary->totalVat->minorAmount());
        $this->assertSame(6910, $summary->totalGross->minorAmount());
        $this->assertSame($summary->totalGross->minorAmount(), $summary->totalNet->plus($summary->totalVat)->minorAmount());
    }

    public function test_aggregate_gross_lines_and_proportional_gross_allocation(): void
    {
        $summary = $this->calculator()->summarize(
            lines: [
                VatLineInput::fromGross(Money::ofMinor(1270, 'HUF'), 2700, 1, 'standard'),
                VatLineInput::fromGross(Money::ofMinor(1050, 'HUF'), 500, 2, 'reduced_2'),
            ],
            strategy: VatRoundingStrategy::Aggregate,
        );

        $this->assertSame(3000, $summary->totalNet->minorAmount());
        $this->assertSame(370, $summary->totalVat->minorAmount());
        $this->assertSame(3370, $summary->totalGross->minorAmount());

        $allocation = $this->calculator()->allocateGross(
            Money::ofMinor(300, 'HUF'),
            [
                $this->calculator()->fromGross(Money::ofMinor(1000, 'HUF'), 2700, 'standard'),
                $this->calculator()->fromGross(Money::ofMinor(2000, 'HUF'), 500, 'reduced_2'),
            ],
        );

        $this->assertSame(300, $allocation->totalGross->minorAmount());
        $this->assertSame(100, $allocation->lines[0]->gross->minorAmount());
        $this->assertSame(200, $allocation->lines[1]->gross->minorAmount());
        $this->assertSame(21, $allocation->lines[0]->vat->minorAmount());
        $this->assertSame(10, $allocation->lines[1]->vat->minorAmount());
        $this->assertSame(269, $allocation->totalNet->minorAmount());
        $this->assertSame(31, $allocation->totalVat->minorAmount());
    }

    public function test_summarizing_mixed_currencies_throws_currency_mismatch(): void
    {
        $this->expectException(CurrencyMismatch::class);

        $this->calculator()->summarize([
            VatLineInput::fromNet(Money::ofMinor(1000, 'HUF'), 2700),
            VatLineInput::fromNet(Money::ofMinor(1000, 'EUR'), 2700),
        ]);
    }

    /**
     * @return iterable<string, array{RoundingRule}>
     */
    public static function nonVatRoundingRules(): iterable
    {
        yield 'cash 5' => [RoundingRule::Cash5];
        yield 'ending 90' => [RoundingRule::Ending90];
    }

    #[DataProvider('nonVatRoundingRules')]
    public function test_vat_calculator_rejects_cash_and_price_ending_rounding_rules(RoundingRule $rule): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->fromNet(Money::ofMinor(1000, 'HUF'), 2700, 'standard', $rule);
    }

    #[DataProvider('nonVatRoundingRules')]
    public function test_vat_calculator_rejects_cash_and_price_ending_rules_in_from_gross_and_summarize(RoundingRule $rule): void
    {
        $caughtFromGross = false;

        try {
            $this->calculator()->fromGross(Money::ofMinor(1270, 'HUF'), 2700, 'standard', $rule);
        } catch (InvalidArgumentException) {
            $caughtFromGross = true;
        }

        $this->assertTrue($caughtFromGross);

        $this->expectException(InvalidArgumentException::class);
        $this->calculator()->summarize(
            [VatLineInput::fromNet(Money::ofMinor(1000, 'HUF'), 2700)],
            VatRoundingStrategy::PerLine,
            $rule,
        );
    }

    public function test_allocate_gross_rejects_negative_breakdown_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->allocateGross(
            Money::ofMinor(300, 'HUF'),
            [
                $this->calculator()->fromGross(Money::ofMinor(1000, 'HUF'), 2700, 'standard'),
                $this->calculator()->fromGross(Money::ofMinor(-100, 'HUF'), 500, 'reduced_2'),
            ],
        );
    }

    public function test_vat_rate_resolution_normalizes_date_to_application_timezone(): void
    {
        $this->app->make(CountryVatSeeder::class)->run();
        config(['app.timezone' => 'Europe/Budapest']);

        $beforeMidnightLocal = CarbonImmutable::parse('2024-12-31 22:30:00', 'UTC');
        $afterMidnightLocal = CarbonImmutable::parse('2024-12-31 23:30:00', 'UTC');

        $this->assertSame(2000, $this->resolver()->resolve('SK', 'standard', $beforeMidnightLocal)->rateBasisPoints);
        $this->assertSame(2300, $this->resolver()->resolve('SK', 'standard', $afterMidnightLocal)->rateBasisPoints);
    }

    private function calculator(): VatCalculator
    {
        return $this->app->make(VatCalculator::class);
    }

    private function resolver(): VatRateResolver
    {
        return $this->app->make(VatRateResolver::class);
    }
}
