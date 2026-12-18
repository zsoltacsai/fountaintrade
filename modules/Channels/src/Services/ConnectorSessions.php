<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Models\Connection;

final readonly class ConnectorSessions
{
    public function __construct(private ConnectorRegistry $registry, private OutboundTargets $urls, private CredentialRefresher $refresher) {}

    /**
     * @param  list<ConnectionStatus>  $allowed
     *
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    public function open(int $connectionId, array $allowed): ConnectorSession
    {
        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

        if (! in_array($connection->status, $allowed, true)) {
            throw InvalidChannelOperation::because('invalid_transition');
        }

        if ($this->refresher->refreshIfDue($connection->id)) {
            $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
        }

        return new ConnectorSession($this->registry->get($connection->connector), $connection->access($this->urls->target($connection->base_url)));
    }
}
