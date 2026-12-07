<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class RevertResult
{
    private function __construct(
        public RevertOutcome $outcome,
        public ?string $reason = null,
    ) {}

    public static function reverted(): self
    {
        return new self(RevertOutcome::Reverted);
    }

    public static function skipped(string $reason): self
    {
        return new self(RevertOutcome::Skipped, $reason);
    }

    public function isReverted(): bool
    {
        return $this->outcome === RevertOutcome::Reverted;
    }
}
