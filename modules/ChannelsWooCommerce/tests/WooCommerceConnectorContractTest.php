<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\Testing\AbstractChannelReadContract;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\ChannelsWooCommerce\Tests\Support\FakeWooCommerceStore;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;

final class WooCommerceConnectorContractTest extends AbstractChannelReadContract
{
    protected function makeConnector(StoreScenario $scenario): ChannelConnector
    {
        $store = new FakeWooCommerceStore($scenario->products, $scenario->failure, $scenario->failureRetryAfter);

        return new WooCommerceConnector(new WooCommerceClient($store->factory()));
    }

    protected function operationsFailingWith(ConnectorFailureReason $reason): array
    {
        return match ($reason) {
            ConnectorFailureReason::UnsupportedVersion => ['verify'],
            ConnectorFailureReason::BlockedAddress => [],
            default => parent::operationsFailingWith($reason),
        };
    }

    protected function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['consumer_key' => 'ck_public', 'consumer_secret' => self::SECRET]);
    }
}
