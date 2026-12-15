<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Countries;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Countries\CapabilityLevel;
use FountainTrade\Core\Contracts\Countries\CountryNotFound;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CountryRegistryTest extends TestCase
{
    use RefreshDatabase;

    private const array EU_27_AND_GB_US = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES',
        'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU',
        'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
        'GB', 'US',
    ];

    public function test_the_container_resolves_the_country_repository(): void
    {
        $this->assertInstanceOf(CountryRepository::class, $this->app->make(CountryRepository::class));
    }

    public function test_the_installer_runs_the_reference_seed_in_the_expand_phase(): void
    {
        $this->assertContains('ft:reference:seed', config('deploy.expand_commands'));
    }

    public function test_seeder_populates_eu27_uk_and_us_with_correct_capability_levels_and_is_idempotent(): void
    {
        $this->assertTrue(Schema::hasTable('core_countries'));
        $this->assertTrue(Schema::hasTable('core_vat_rates'));

        $this->assertSame(0, Artisan::call('ft:reference:seed'));
        $this->app->make(CountryVatSeeder::class)->run();

        $repository = $this->app->make(CountryRepository::class);
        $countries = $repository->all();

        $this->assertCount(29, $countries);

        $codes = array_map(static fn ($country): string => $country->code, $countries);
        sort($codes);
        $expected = self::EU_27_AND_GB_US;
        sort($expected);
        $this->assertSame($expected, $codes);

        $hu = $repository->get('hu');
        $this->assertSame('HU', $hu->code);
        $this->assertSame(CapabilityLevel::Full, $hu->capabilityLevel);
        $this->assertSame('HUF', $hu->defaultCurrency);
        $this->assertSame('hu', $hu->defaultLocale);
        $this->assertSame('Europe/Budapest', $hu->defaultTimezone);
        $this->assertTrue($hu->taxIdFormat['vies'] ?? false);

        $fullCountries = $repository->byCapability(CapabilityLevel::Full);
        $this->assertCount(1, $fullCountries);
        $this->assertSame('HU', $fullCountries[0]->code);

        $commercialCountries = $repository->byCapability(CapabilityLevel::Commercial);
        $this->assertCount(28, $commercialCountries);

        foreach ($commercialCountries as $country) {
            $this->assertNotSame('HU', $country->code);
            $this->assertSame(CapabilityLevel::Commercial, $country->capabilityLevel);
        }

        $gr = $repository->get('GR');
        $this->assertSame('EL', $gr->taxIdFormat['eu_vat_prefix'] ?? null);

        $us = $repository->get('US');
        $this->assertSame('USD', $us->defaultCurrency);
        $this->assertTrue($us->addressFormat['requires_state'] ?? false);
        $this->assertSame('Letter', $us->addressFormat['paper_size'] ?? null);
    }

    public function test_unknown_country_returns_null_on_find_and_throws_on_get(): void
    {
        $repository = $this->app->make(CountryRepository::class);

        $this->assertNull($repository->find('ZZ'));

        $this->expectException(CountryNotFound::class);
        $repository->get('ZZ');
    }

    public function test_seeder_populates_hungarian_and_eu_vat_rates(): void
    {
        $this->app->make(CountryVatSeeder::class)->run();

        $resolver = $this->app->make(VatRateResolver::class);
        $today = CarbonImmutable::parse('2026-11-28');

        $huRates = $resolver->forCountry('HU', $today);
        $huByCode = [];
        foreach ($huRates as $rate) {
            $huByCode[$rate->code] = $rate->rateBasisPoints;
        }

        $this->assertSame([
            'standard' => 2700,
            'reduced_1' => 1800,
            'reduced_2' => 500,
            'aam' => 0,
            'tam' => 0,
            'zero' => 0,
        ], $huByCode);

        $this->assertSame(1900, $resolver->resolve('DE', 'standard', $today)->rateBasisPoints);
        $this->assertSame(700, $resolver->resolve('DE', 'reduced_1', $today)->rateBasisPoints);
        $this->assertSame(2000, $resolver->resolve('AT', 'standard', $today)->rateBasisPoints);
        $this->assertSame(2300, $resolver->resolve('SK', 'standard', $today)->rateBasisPoints);
        $this->assertSame(2100, $resolver->resolve('CZ', 'standard', $today)->rateBasisPoints);
        $this->assertSame(2300, $resolver->resolve('PL', 'standard', $today)->rateBasisPoints);
        $this->assertSame(1900, $resolver->resolve('RO', 'standard', $today)->rateBasisPoints);
        $this->assertSame(550, $resolver->resolve('FR', 'reduced_2', $today)->rateBasisPoints);
        $this->assertSame(2000, $resolver->resolve('GB', 'standard', $today)->rateBasisPoints);
        $this->assertSame(0, $resolver->resolve('US', 'exempt', $today)->rateBasisPoints);
    }
}
