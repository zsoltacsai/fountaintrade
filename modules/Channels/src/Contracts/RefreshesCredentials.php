<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

interface RefreshesCredentials
{
    public const int CONNECT_TIMEOUT_SECONDS = 3;

    public const int TIMEOUT_SECONDS = 10;

    public function credentialsExpireAt(ConnectionAccess $access): ?CarbonImmutable;

    /**
     * @return array<string, string>
     *
     * @throws ConnectorFailure
     */
    public function refreshCredentials(ConnectionAccess $access): array;
}
