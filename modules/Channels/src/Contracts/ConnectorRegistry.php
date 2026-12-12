<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

interface ConnectorRegistry
{
    /**
     * @throws InvalidChannelOperation
     */
    public function register(string $key, ChannelConnector $connector): void;

    /**
     * @throws InvalidChannelOperation
     */
    public function get(string $key): ChannelConnector;

    /**
     * @return list<string>
     */
    public function keys(): array;
}
