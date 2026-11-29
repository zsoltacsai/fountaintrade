<?php

declare(strict_types=1);

namespace FountainTrade\Core\Calendar;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Calendar\NameDays;

final class HungarianNameDays implements NameDays
{
    private const string LOCALE = 'hu';

    /**
     * @var array<string, list<string>>|null
     */
    private ?array $calendar = null;

    /**
     * @return list<string>
     */
    public function forDate(CarbonImmutable $date): array
    {
        return $this->calendar()[$date->format('m-d')] ?? [];
    }

    public function supports(string $locale): bool
    {
        $normalized = mb_strtolower($locale);

        return $normalized === self::LOCALE
            || str_starts_with($normalized, self::LOCALE.'_')
            || str_starts_with($normalized, self::LOCALE.'-');
    }

    /**
     * @return array<string, list<string>>
     */
    private function calendar(): array
    {
        if ($this->calendar === null) {
            /** @var array<string, list<string>> $calendar */
            $calendar = require dirname(__DIR__, 2).'/resources/name-days/hu.php';
            $this->calendar = $calendar;
        }

        return $this->calendar;
    }
}
