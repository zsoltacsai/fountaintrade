<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use InvalidArgumentException;

final readonly class Principal
{
    /**
     * @param  list<ToolRisk>  $scopes
     */
    public function __construct(
        public int $userId,
        public int $tenantId,
        public array $scopes = [ToolRisk::Read],
    ) {
        if ($userId < 1 || $tenantId < 1) {
            throw new InvalidArgumentException('A principal is one user acting in one tenant.');
        }
    }

    public function allows(ToolRisk $risk): bool
    {
        return in_array($risk, $this->scopes, true);
    }
}
