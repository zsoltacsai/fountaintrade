<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportField
{
    /**
     * @param  list<string>  $enumValues
     * @param  array<string, string>  $enumAliases
     * @param  list<string>  $aliases
     */
    public function __construct(
        public string $key,
        public string $labelKey,
        public ImportFieldType $type = ImportFieldType::Text,
        public bool $required = false,
        public ?int $maxLength = null,
        public array $enumValues = [],
        public array $enumAliases = [],
        public array $aliases = [],
        public bool $isKey = false,
    ) {}
}
