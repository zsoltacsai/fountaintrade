<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportRecord;

final readonly class BuiltRow
{
    /**
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportRecord $record,
        public array $issues,
        public bool $blank,
    ) {}

    public function hasErrors(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->isError()) {
                return true;
            }
        }

        return false;
    }
}
