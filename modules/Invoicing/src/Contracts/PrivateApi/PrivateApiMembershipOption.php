<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

final readonly class PrivateApiMembershipOption
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(
        public int $userId,
        public string $userName,
        public string $userEmail,
        public int $tenantId,
        public string $tenantName,
        public array $problems,
    ) {}

    public function eligible(): bool
    {
        return $this->problems === [];
    }
}
