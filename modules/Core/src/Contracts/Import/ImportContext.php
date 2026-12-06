<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportContext
{
    /**
     * @param  array<string, string>  $options
     */
    public function __construct(
        public int $runId,
        public ?int $actorId,
        public ImportMode $mode,
        public array $options = [],
    ) {}

    public function option(string $key, string $default = ''): string
    {
        return $this->options[$key] ?? $default;
    }
}
