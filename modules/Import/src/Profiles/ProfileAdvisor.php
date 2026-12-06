<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

use FountainTrade\Import\Models\ImportRun;

final readonly class ProfileAdvisor
{
    public function __construct(
        private ProfileRepository $profiles,
        private ProfileDetector $detector,
    ) {}

    /**
     * @param  array<int, list<string>>  $top
     */
    public function advise(ImportRun $run, array $top, ?string $requested): ProfileAdvice
    {
        $available = $this->profiles->supporting($run->target, $run->format);
        $matches = $this->detector->detect($top, $run->target, $run->format);

        $detected = $matches[0] ?? null;

        if ($detected !== null && isset($matches[1]) && $matches[1]->matched === $detected->matched) {
            $detected = null;
        }

        $key = $requested ?? $run->profile;
        $selected = $key === null || $key === '' ? null : array_find($available, static fn (ImportProfile $profile): bool => $profile->key === $key);

        return new ProfileAdvice(
            $available,
            $selected,
            $selected === null ? null : $this->detector->headerRow($selected, $top),
            $detected,
        );
    }
}
