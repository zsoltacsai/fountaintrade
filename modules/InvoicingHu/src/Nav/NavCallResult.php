<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavCallResult
{
    public function __construct(
        public NavCallOutcome $outcome,
        public string $requestId,
        public ?string $errorCode = null,
        public ?int $httpStatus = null,
        public bool $noResponse = false,
    ) {}

    public function succeeded(): bool
    {
        return $this->outcome === NavCallOutcome::Ok;
    }
}
