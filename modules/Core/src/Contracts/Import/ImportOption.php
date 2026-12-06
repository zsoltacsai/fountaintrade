<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportOption
{
    /**
     * @param  list<string>  $values
     * @param  array<string, string>  $valueLabelKeys
     */
    public function __construct(
        public string $key,
        public string $labelKey,
        public array $values,
        public string $default,
        public ?string $helpKey = null,
        public array $valueLabelKeys = [],
    ) {}
}
