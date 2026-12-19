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
        public Surface $surface = Surface::Assistant,
        public ?string $tokenKeyId = null,
        public ?int $conversationId = null,
        public ?string $requestId = null,
    ) {
        if ($userId < 1 || $tenantId < 1) {
            throw new InvalidArgumentException('A principal is one user acting in one tenant.');
        }

        if ($tokenKeyId !== null && preg_match('/^[A-Za-z0-9]{1,12}$/', $tokenKeyId) !== 1) {
            throw new InvalidArgumentException('A token key identifier is at most 12 alphanumeric characters.');
        }

        if ($conversationId !== null && $conversationId < 1) {
            throw new InvalidArgumentException('A conversation identifier is positive.');
        }

        if ($requestId !== null && preg_match('/^[A-Za-z0-9-]{1,36}$/', $requestId) !== 1) {
            throw new InvalidArgumentException('A request identifier is at most 36 characters.');
        }
    }

    public function allows(ToolRisk $risk): bool
    {
        return in_array($risk, $this->scopes, true);
    }
}
