<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportPlan
{
    /**
     * @param  list<string>  $changedFields
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportAction $action,
        public int|string|null $entityId = null,
        public array $changedFields = [],
        public array $issues = [],
        public ?string $key = null,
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
