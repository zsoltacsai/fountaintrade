<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Console;

use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiGrantData;
use Illuminate\Console\Command;

final class ListPrivateApiGrants extends Command
{
    public const string NAME = 'ft:private-api:list';

    protected $signature = 'ft:private-api:list';

    protected $description = 'List the access grants of the concealed invoice API';

    public function handle(PrivateApiAccess $access): int
    {
        $rows = array_map(static fn (PrivateApiGrantData $grant): array => [
            $grant->id,
            $grant->tenantId,
            $grant->userEmail,
            $grant->mode->value,
            $grant->status,
            $grant->expiresAt->toDateTimeString(),
            $grant->activeTokens,
        ], $access->grants());

        $this->table(['Grant', 'Tenant', 'User', 'Mode', 'Status', 'Expires', 'Active tokens'], $rows);

        return self::SUCCESS;
    }
}
