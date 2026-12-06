<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileDetector
{
    public const int SEARCH_ROWS = 20;

    public function __construct(private ProfileRepository $profiles) {}

    /**
     * @param  array<int, list<string>>  $rows
     * @return list<ProfileMatch>
     */
    public function detect(array $rows, string $targetKey, string $format): array
    {
        $matches = [];

        foreach ($this->profiles->supporting($targetKey, $format) as $profile) {
            $match = $this->headerRow($profile, $rows);

            if ($match !== null) {
                $matches[] = $match;
            }
        }

        usort($matches, static fn (ProfileMatch $left, ProfileMatch $right): int => [$right->matched, $left->profile->key] <=> [$left->matched, $right->profile->key]);

        return $matches;
    }

    /**
     * @param  array<int, list<string>>  $rows
     */
    public function headerRow(ImportProfile $profile, array $rows): ?ProfileMatch
    {
        $best = null;

        foreach ($rows as $number => $cells) {
            if ($number > self::SEARCH_ROWS) {
                break;
            }

            $resolved = $profile->resolveColumns($cells);

            if ($profile->missingRequired($resolved) !== []) {
                continue;
            }

            if ($best === null || count($resolved) > $best->matched) {
                $best = new ProfileMatch($profile, $number, count($resolved));
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $headers
     */
    public function fits(ImportProfile $profile, array $headers): bool
    {
        return $profile->missingRequired($profile->resolveColumns($headers)) === [];
    }
}
