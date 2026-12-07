<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class RetentionRule
{
    public function __construct(
        public string $id,
        public string $module,
        public string $data,
        public RetentionPeriodKind $periodKind,
        public ?int $days,
        public RetentionBasis $basis,
        public RetentionAction $action,
        public bool $accountingException,
        public ?string $enforcedBy,
        public ?string $note = null,
    ) {}
}
