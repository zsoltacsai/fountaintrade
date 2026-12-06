<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileAdvice
{
    /**
     * @param  list<ImportProfile>  $available
     */
    public function __construct(
        public array $available,
        public ?ImportProfile $selected,
        public ?ProfileMatch $selectedMatch,
        public ?ProfileMatch $detected,
    ) {}
}
