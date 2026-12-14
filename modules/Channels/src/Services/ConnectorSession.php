<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;

final readonly class ConnectorSession
{
    public function __construct(public ChannelConnector $connector, public ConnectionAccess $access) {}
}
