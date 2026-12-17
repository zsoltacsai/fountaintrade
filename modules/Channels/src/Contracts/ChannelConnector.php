<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;
use SensitiveParameter;

interface ChannelConnector
{
    public function key(): string;

    public function capabilities(): ConnectorCapabilities;

    /**
     * @throws ConnectorFailure
     */
    public function verify(ConnectionAccess $access): StoreProfile;

    /**
     * @throws ConnectorFailure
     */
    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage;

    /**
     * @param  list<OutboundStock>  $items
     *
     * @throws ConnectorFailure
     */
    public function pushStock(ConnectionAccess $access, array $items): PushResult;

    /**
     * @param  list<OutboundPrice>  $items
     *
     * @throws ConnectorFailure
     */
    public function pushPrices(ConnectionAccess $access, array $items): PushResult;

    /**
     * @param  list<OutboundProduct>  $items
     *
     * @throws ConnectorFailure
     */
    public function upsertProducts(ConnectionAccess $access, array $items): PushResult;

    /**
     * @return list<RemoteWebhook>
     *
     * @throws ConnectorFailure
     */
    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array;

    /**
     * @return list<RemoteWebhook>
     *
     * @throws ConnectorFailure
     */
    public function listWebhooks(ConnectionAccess $access): array;

    /**
     * @param  list<string>  $externalIds
     *
     * @throws ConnectorFailure
     */
    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void;

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $secrets
     */
    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice;

    /**
     * @throws ConnectorFailure
     */
    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder;

    /**
     * @throws ConnectorFailure
     */
    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage;
}
