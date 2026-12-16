<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

final readonly class ResolvedCorrection
{
    /**
     * @param  array<string, mixed>  $block
     */
    public function __construct(
        public string $type,
        public int $originalDocumentId,
        public int $modificationIndex,
        public array $block,
    ) {}
}
