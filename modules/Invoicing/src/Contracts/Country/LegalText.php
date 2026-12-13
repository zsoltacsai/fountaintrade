<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class LegalText
{
    /**
     * @param  array<string, string|int>  $parameters
     */
    public function __construct(
        public string $translationKey,
        public array $parameters = [],
        public ?string $legalReference = null,
    ) {}
}
