<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

final readonly class ToolOutput
{
    /**
     * @param  list<array<string, scalar|null>>  $rows
     * @param  array<string, scalar|null>  $summary
     */
    public function __construct(
        public array $rows = [],
        public array $summary = [],
        public bool $truncated = false,
    ) {}

    /**
     * @param  array<string, scalar|null>  $fields
     */
    public static function record(array $fields): self
    {
        return new self([$fields]);
    }
}
