<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class CountryDisclosure
{
    /**
     * @param  list<string>  $performs
     * @param  list<string>  $doesNotPerform
     */
    public function __construct(
        public array $performs,
        public array $doesNotPerform,
    ) {}
}
