<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use FountainTrade\Ai\Llm\ModelUsage;

final readonly class StockAdvice
{
    /**
     * @param  array<string, string>  $explanations  model text by finding key, display only
     */
    public function __construct(
        public StockAnalysis $analysis,
        public array $explanations,
        public ?string $unavailableReason = null,
        public ?string $profile = null,
        public ?string $model = null,
        public ModelUsage $usage = new ModelUsage,
    ) {}

    public function explanation(StockFinding $finding): ?string
    {
        return $this->explanations[$finding->key()] ?? null;
    }
}
