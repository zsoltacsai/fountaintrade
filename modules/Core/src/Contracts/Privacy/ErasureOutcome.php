<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class ErasureOutcome
{
    public function __construct(
        public string $source,
        public int $anonymized = 0,
        public int $deleted = 0,
        public int $retained = 0,
        public ?string $retentionBasis = null,
    ) {}

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'anonymized' => $this->anonymized,
            'deleted' => $this->deleted,
            'retained' => $this->retained,
            'retention_basis' => $this->retentionBasis,
        ];
    }
}
