<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Customers\Models\Customer;

final readonly class Resolution
{
    /**
     * @param  list<string>  $changed
     * @param  list<ImportIssue>  $issues
     * @param  array<string, mixed>  $merged
     */
    public function __construct(
        public ImportAction $action,
        public ?Customer $existing,
        public ?string $key,
        public array $changed,
        public array $issues,
        public array $merged,
    ) {}

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function invalid(array $issues, ?Customer $existing = null, ?string $key = null): self
    {
        return new self(ImportAction::Invalid, $existing, $key, [], $issues, []);
    }
}
