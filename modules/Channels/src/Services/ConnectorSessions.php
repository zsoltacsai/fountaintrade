<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Models\Connection;

final readonly class ConnectorSessions
{
    public function __construct(private ConnectorRegistry $registry, private OutboundTargets $urls, private CredentialRefresher $refresher, private ChannelsGate $gate) {}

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

        $connector = $this->registry->get($connection->connector);

        if ($connector instanceof RequiresFeature && $connector->featureFlag() !== null) {
            $this->gate->assert($connector->featureFlag());
        }

        if ($this->refresher->refreshIfDue($connection->id)) {
            $connection->refresh();
        }

        return new ConnectorSession($connector, $connection->access($this->urls->target($connection->base_url)));
    }
}
