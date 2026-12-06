<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Import;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportIssue;

final readonly class ProductResolution
{
    /**
     * @param  list<string>  $changed
     * @param  list<ImportIssue>  $issues
     * @param  array<string, mixed>  $merged
     */
    public function __construct(
        public ImportAction $action,
        public ?Product $existing,
        public ?string $key,
        public array $changed,
        public array $issues,
        public array $merged,
    ) {}

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function invalid(array $issues, ?Product $existing = null, ?string $key = null): self
    {
        return new self(ImportAction::Invalid, $existing, $key, [], $issues, []);
    }
}
