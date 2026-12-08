<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PrivacyRequests
{
    public const string ACTION_PREFIX = 'privacy.request.';

    public function open(
        ?int $tenantId,
        PrivacyRequestType $type,
        string $subjectType,
        int|string $subjectId,
        string $channel,
        ?int $requestedBy = null,
    ): PrivacyRequestData;

    public function find(int $id, ?int $tenantId): ?PrivacyRequestData;

    /**
     * @return list<PrivacyRequestData>
     */
    public function forTenant(int $tenantId): array;

    /**
     * @param  array<string, mixed>  $outcome
     */
    public function complete(int $id, ?int $tenantId, ?int $handledBy, array $outcome = []): PrivacyRequestData;

    public function reject(int $id, ?int $tenantId, ?int $handledBy, string $reason): PrivacyRequestData;

    public function extend(int $id, ?int $tenantId, ?int $handledBy): PrivacyRequestData;
}
