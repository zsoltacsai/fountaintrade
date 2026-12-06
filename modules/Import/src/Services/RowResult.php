<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportOutcome;

final readonly class RowResult
{
    /**
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportOutcome $outcome,
        public int|string|null $entityId,
        public ?string $key,
        public array $issues,
        public bool $persisted = false,
    ) {}

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function failed(array $issues): self
    {
        return new self(ImportOutcome::Failed, null, null, $issues);
    }

    public function asDuplicate(): self
    {
        return new self(ImportOutcome::Failed, null, null, [...$this->issues, new ImportIssue('duplicate_key_in_file')]);
    }
}
