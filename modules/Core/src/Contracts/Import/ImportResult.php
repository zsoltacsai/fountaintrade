<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportResult
{
    /**
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportOutcome $outcome,
        public int|string|null $entityId = null,
        public array $issues = [],
        public ?string $key = null,
        public ?ImportChange $change = null,
    ) {}
}
