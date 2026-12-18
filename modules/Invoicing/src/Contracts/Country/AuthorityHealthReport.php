<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class AuthorityHealthReport
{
    /**
     * @param  list<AuthorityOpenOutage>  $openOutages
     * @param  list<AuthorityOperationStat>  $operations
     */
    public function __construct(
        public int $windowHours,
        public array $openOutages,
        public array $operations,
    ) {}

    public function breakerOpen(): bool
    {
        return $this->openOutages !== [];
    }
}
