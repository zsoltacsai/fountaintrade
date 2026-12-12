<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;

final class InMemoryConnectorRegistry implements ConnectorRegistry
{
    /**
     * @var array<string, ChannelConnector>
     */
    private array $connectors = [];

    public function register(string $key, ChannelConnector $connector): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/', $key) !== 1) {
            throw InvalidChannelOperation::invalidConnectorKey($key);
        }

        if ($connector->key() !== $key) {
            throw InvalidChannelOperation::connectorKeyMismatch($key, $connector->key());
        }

        if (isset($this->connectors[$key])) {
            throw InvalidChannelOperation::connectorAlreadyRegistered($key);
        }

        $this->connectors[$key] = $connector;
    }

    public function get(string $key): ChannelConnector
    {
        return $this->connectors[$key] ?? throw InvalidChannelOperation::unknownConnector($key);
    }

    public function keys(): array
    {
        $keys = array_keys($this->connectors);
        sort($keys);

        return $keys;
    }
}
