<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileTarget
{
    /**
     * @param  array<string, string>  $columns
     * @param  array<string, string>  $options
     * @param  list<ProfileRowRule>  $rowRules
     * @param  list<ProfileRecordRule>  $recordRules
     * @param  array<string, list<int>>  $leadingZeroLengths
     */
    public function __construct(
        public string $key,
        public array $columns,
        public array $options,
        public array $rowRules,
        public array $recordRules,
        public array $leadingZeroLengths,
    ) {}
}
