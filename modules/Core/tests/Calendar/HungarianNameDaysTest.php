<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Calendar;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Calendar\HungarianNameDays;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class HungarianNameDaysTest extends TestCase
{
    public function test_the_container_resolves_the_contract(): void
    {
        $this->assertInstanceOf(HungarianNameDays::class, $this->app->make(NameDays::class));
    }

    public function test_it_knows_well_known_days(): void
    {
        $calendar = $this->app->make(NameDays::class);

        $this->assertSame(['Fruzsina'], $calendar->forDate(CarbonImmutable::parse('2026-01-01')));
        $this->assertSame(['Kristóf'], $calendar->forDate(CarbonImmutable::parse('2026-03-15')));
        $this->assertSame(['István'], $calendar->forDate(CarbonImmutable::parse('2026-08-20')));
        $this->assertSame(['Eugénia'], $calendar->forDate(CarbonImmutable::parse('2026-12-25')));
        $this->assertSame(['Mária'], $calendar->forDate(CarbonImmutable::parse('2026-12-08')));
    }

    public function test_it_returns_no_names_on_the_leap_day(): void
    {
        $this->assertSame([], $this->app->make(NameDays::class)->forDate(CarbonImmutable::parse('2024-02-29')));
    }

    public function test_every_day_of_the_year_has_a_name_except_the_leap_day(): void
    {
        $calendar = $this->app->make(NameDays::class);
        $date = CarbonImmutable::parse('2024-01-01');
        $empty = [];

        for ($i = 0; $i < 366; $i++) {
            $names = $calendar->forDate($date);

            if ($names === []) {
                $empty[] = $date->format('m-d');
            }

            foreach ($names as $name) {
                $this->assertNotSame('', trim($name));
            }

            $date = $date->addDay();
        }

        $this->assertSame(['02-29'], $empty);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function locales(): array
    {
        return [
            'hungarian' => ['hu', true],
            'hungarian regional' => ['hu_HU', true],
            'hungarian dashed' => ['hu-HU', true],
            'english' => ['en', false],
            'german' => ['de', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('locales')]
    public function test_it_supports_only_hungarian_locales(string $locale, bool $supported): void
    {
        $this->assertSame($supported, $this->app->make(NameDays::class)->supports($locale));
    }
}
