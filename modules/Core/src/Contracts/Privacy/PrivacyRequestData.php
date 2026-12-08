<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

final readonly class PrivacyRequestData
{
    /**
     * @param  array<string, mixed>  $outcome
     */
    public function __construct(
        public int $id,
        public ?int $tenantId,
        public PrivacyRequestType $type,
        public PrivacyRequestStatus $status,
        public string $subjectType,
        public int|string $subjectId,
        public string $regime,
        public string $channel,
        public ?int $requestedBy,
        public ?int $handledBy,
        public CarbonImmutable $receivedAt,
        public CarbonImmutable $dueAt,
        public ?CarbonImmutable $extendedUntil,
        public ?CarbonImmutable $completedAt,
        public ?string $rejectionReason,
        public array $outcome,
    ) {}

    public function effectiveDueAt(): CarbonImmutable
    {
        return $this->extendedUntil ?? $this->dueAt;
    }

    public function isOverdue(CarbonImmutable $now): bool
    {
        return $this->status === PrivacyRequestStatus::Open && $this->effectiveDueAt()->lessThan($now);
    }
}
