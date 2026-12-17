<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\StoreProfile;
use LogicException;

final readonly class StubConnector implements ChannelConnector
{
    public function __construct(private string $key) {}

    public function key(): string
    {
        return $this->key;
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(100, [FieldGroup::Stock, FieldGroup::Price], true, PriceBasis::StoreDeclared, true);
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        throw new LogicException('stub');
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        throw new LogicException('stub');
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        throw new LogicException('stub');
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        throw new LogicException('stub');
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        throw new LogicException('stub');
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, string $secret): array
    {
        throw new LogicException('stub');
    }

    public function listWebhooks(ConnectionAccess $access): array
    {
        throw new LogicException('stub');
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void
    {
        throw new LogicException('stub');
    }

    public function verifyWebhook(string $rawBody, array $headers, array $secrets): ?InboundNotice
    {
        throw new LogicException('stub');
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        throw new LogicException('stub');
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        throw new LogicException('stub');
    }
}
