<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use Carbon\CarbonImmutable;

final readonly class PrivateApiCallData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $grantId,
        public string $keyId,
        public string $method,
        public string $route,
        public int $status,
        public ?string $errorCode,
        public ?int $invoiceId,
        public ?string $ip,
        public string $requestId,
        public int $durationMs,
        public bool $replayed,
        public CarbonImmutable $occurredAt,
    ) {}
}
