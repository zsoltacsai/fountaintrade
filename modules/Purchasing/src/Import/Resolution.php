<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class Resolution
{
    /**
     * @param  list<string>  $changed
     * @param  list<ImportIssue>  $issues
     * @param  array<string, mixed>  $merged
     */
    public function __construct(
        public ImportAction $action,
        public ?Supplier $existing,
        public ?string $key,
        public array $changed,
        public array $issues,
        public array $merged,
    ) {}

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function invalid(array $issues, ?Supplier $existing = null, ?string $key = null): self
    {
        return new self(ImportAction::Invalid, $existing, $key, [], $issues, []);
    }
}
