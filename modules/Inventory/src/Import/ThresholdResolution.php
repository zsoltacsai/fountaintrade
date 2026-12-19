<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportIssue;

final readonly class ThresholdResolution
{
    /**
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportAction $action,
        public ?int $productId,
        public ?int $locationId,
        public ?string $key,
        public array $issues,
        public ?int $targetMillis = null,
        public ?int $currentMillis = null,
    ) {}

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function invalid(array $issues, ?int $productId = null, ?int $locationId = null, ?string $key = null): self
    {
        return new self(ImportAction::Invalid, $productId, $locationId, $key, $issues);
    }
}
