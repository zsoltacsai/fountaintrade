<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Tests\Support\AbstractChannelConnectorContract;
use FountainTrade\Channels\Tests\Support\FakeConnector;
use FountainTrade\Channels\Tests\Support\StoreScenario;

final class FakeConnectorTest extends AbstractChannelConnectorContract
{
    protected function makeConnector(StoreScenario $scenario): ChannelConnector
    {
        return new FakeConnector($scenario);
    }
}
