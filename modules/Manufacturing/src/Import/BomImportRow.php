<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Manufacturing\Models\Bom;

final readonly class BomImportRow
{
    public ?int $bomId;

    /**
     * @param  list<ImportIssue>  $issues
     */
    public function __construct(
        public ImportAction $action,
        public ?int $outputId,
        public ?int $componentId,
        public ?string $key,
        public array $issues,
        public ?int $outputMillis = null,
        public ?int $quantityMillis = null,
        public ?int $lossBasisPoints = null,
        public ?Bom $draft = null,
    ) {
        $this->bomId = $draft?->id;
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    public static function invalid(array $issues, ?int $outputId, ?int $componentId, ?string $key, ?Bom $draft = null): self
    {
        return new self(ImportAction::Invalid, $outputId, $componentId, $key, $issues, draft: $draft);
    }
}
