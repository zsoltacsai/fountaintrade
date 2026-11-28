<?php

declare(strict_types=1);

namespace App\Deploy;

final readonly class ContractDecision
{
    public function __construct(
        public string $migration,
        public string $path,
        public ContractStatus $status,
        public string $reason,
        public ?SemanticVersion $unusedSince = null,
    ) {}
}
