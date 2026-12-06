<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportRecord
{
    /**
     * @param  array<string, scalar|null>  $values
     */
    public function __construct(
        public int $rowNumber,
        public array $values,
    ) {}

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->values);
    }

    public function get(string $field): string|int|float|bool|null
    {
        return $this->values[$field] ?? null;
    }
}
