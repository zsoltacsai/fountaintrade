<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\Testing\AbstractChannelConnectorContract;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Tests\Support\FakeConnector;

final class FakeConnectorTest extends AbstractChannelConnectorContract
{
    protected function makeConnector(StoreScenario $scenario): ChannelConnector
    {
        return new FakeConnector($scenario);
    }

    protected function webhookHeaders(string $rawBody, string $secret): array
    {
        return [FakeConnector::SIGNATURE_HEADER => FakeConnector::signature($rawBody, $secret)];
    }

    protected function webhookBody(string $deliveryId = 'd-1'): string
    {
        return json_encode(['id' => $deliveryId, 'topic' => 'order.updated', 'resource' => 'order', 'resource_id' => '501'], JSON_THROW_ON_ERROR);
    }
}
