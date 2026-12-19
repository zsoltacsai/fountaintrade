<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Contracts\StoreProfile;
use FountainTrade\ChannelsShopify\Http\ShopifyClient;
use SensitiveParameter;

final readonly class ShopifyConnector implements ChannelConnector, RequiresFeature
{
    public const string FLAG = 'channels.shopify';

    public const string KEY = 'shopify';

    private const int BATCH_SIZE = 100;

    private const string VERIFY = 'query { shop { name url currencyCode taxesIncluded } }';

    private const string LIST = 'query($first: Int!, $after: String) { shop { currencyCode } productVariants(first: $first, after: $after) { nodes { id sku barcode price inventoryQuantity title inventoryItem { tracked } product { id title metafield(namespace: "fountaintrade", key: "publish_key") { value } } } pageInfo { hasNextPage endCursor } } }';

    private const string VARIANTS = 'query($ids: [ID!]!) { nodes(ids: $ids) { ... on ProductVariant { id product { id } inventoryItem { id tracked } } } }';

    private const string PRICE_UPDATE = 'mutation($productId: ID!, $variants: [ProductVariantsBulkInput!]!) { productVariantsBulkUpdate(productId: $productId, variants: $variants) { userErrors { field message code } } }';

    private ShopifyInventory $inventory;

    private ShopifyProductPublisher $publisher;

    public function __construct(private ShopifyClient $client)
    {
        $this->inventory = new ShopifyInventory($client);
        $this->publisher = new ShopifyProductPublisher($client, $this->inventory);
    }

    public function featureFlag(): string
    {
        return self::FLAG;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(
            batchSize: self::BATCH_SIZE,
            fieldGroups: [FieldGroup::Stock, FieldGroup::Price, FieldGroup::Product],
            supportsWebhooks: false,
            priceBasis: PriceBasis::StoreDeclared,
            integerStock: true,
            signatureHasTimestamp: false,
            signatureHasNonce: false,
            providesRevision: false,
            storesMetadata: true,
            searchesMetadata: false,
            credentialFields: ['access_token'],
        );
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        $shop = $this->client->execute($access, self::VERIFY)['shop'] ?? null;
        $name = is_array($shop) ? ($shop['name'] ?? null) : null;
        $url = is_array($shop) ? ($shop['url'] ?? null) : null;
        $currency = is_array($shop) ? ($shop['currencyCode'] ?? null) : null;
        $taxes = is_array($shop) ? ($shop['taxesIncluded'] ?? null) : null;

        if (! is_string($name) || $name === '' || ! is_string($url) || ! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return new StoreProfile(
            name: $name,
            url: $url,
            currencyCode: $currency,
            pricesIncludeTax: is_bool($taxes) ? $taxes : null,
            platformVersion: ShopifyClient::apiVersion(),
        );
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        $data = $this->client->execute($access, self::LIST, [
            'first' => max(1, min($limit, self::BATCH_SIZE)),
            'after' => $cursor !== null && $cursor !== '' && strlen($cursor) <= 512 ? $cursor : null,
        ]);

        $shop = $data['shop'] ?? null;
        $currency = is_array($shop) ? ($shop['currencyCode'] ?? null) : null;
        $variants = $data['productVariants'] ?? null;
        $nodes = is_array($variants) ? ($variants['nodes'] ?? null) : null;
        $page = is_array($variants) && is_array($variants['pageInfo'] ?? null) ? $variants['pageInfo'] : [];

        if (! is_string($currency) || ! is_array($nodes)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $items = [];

        foreach ($nodes as $node) {
            $items[] = $this->product($node, $currency);
        }

        $next = ($page['hasNextPage'] ?? false) === true && is_string($page['endCursor'] ?? null) ? $page['endCursor'] : null;

        return new RemoteProductPage($items, $next);
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];
        $valid = [];

        foreach ($items as $item) {
            if (! ShopifyInventory::isGid($item->externalId, 'ProductVariant')) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_external_id');
            } elseif (preg_match('/^\d{1,9}$/', $item->quantity) !== 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_quantity');
            } else {
                $valid[] = $item;
            }
        }

        foreach (array_chunk($valid, self::BATCH_SIZE) as $chunk) {
            $variants = $this->variants($access, array_map(static fn ($item): string => $item->externalId, $chunk));
            $rows = [];
            $keys = [];

            foreach ($chunk as $item) {
                $variant = $variants[$item->externalId] ?? null;

                if ($variant === null) {
                    $results[] = PushItemResult::rejected($item->externalId, 'remote_missing');
                } elseif (! $variant['tracked']) {
                    $results[] = PushItemResult::rejected($item->externalId, 'stock_not_tracked');
                } else {
                    $rows[] = ['inventoryItemId' => $variant['inventoryItemId'], 'quantity' => (int) $item->quantity];
                    $keys[] = $item->externalId;
                }
            }

            if ($rows === []) {
                continue;
            }

            $location = $this->inventory->locationId($access);

            foreach ($this->inventory->set($access, $location, $rows) as $index => $code) {
                $results[] = $code === null ? PushItemResult::ok($keys[$index]) : PushItemResult::rejected($keys[$index], $code);
            }
        }

        return new PushResult($results);
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];
        $valid = [];

        foreach ($items as $item) {
            if (! ShopifyInventory::isGid($item->externalId, 'ProductVariant')) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_external_id');
            } elseif ($item->amountMinor < 1 || ShopifyMoney::amount($item->amountMinor, $item->currencyCode) === null) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_price');
            } else {
                $valid[] = $item;
            }
        }

        foreach (array_chunk($valid, self::BATCH_SIZE) as $chunk) {
            $variants = $this->variants($access, array_map(static fn ($item): string => $item->externalId, $chunk));
            $groups = [];

            foreach ($chunk as $item) {
                $variant = $variants[$item->externalId] ?? null;

                if ($variant === null) {
                    $results[] = PushItemResult::rejected($item->externalId, 'remote_missing');
                } else {
                    $groups[$variant['productId']][] = ['key' => $item->externalId, 'price' => (string) ShopifyMoney::amount($item->amountMinor, $item->currencyCode)];
                }
            }

            foreach ($groups as $productId => $rows) {
                $data = $this->client->execute($access, self::PRICE_UPDATE, [
                    'productId' => $productId,
                    'variants' => array_map(static fn (array $row): array => ['id' => $row['key'], 'price' => $row['price']], $rows),
                ]);

                $payload = $data['productVariantsBulkUpdate'] ?? null;
                $errors = is_array($payload) ? ($payload['userErrors'] ?? null) : null;

                if (! is_array($errors)) {
                    throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
                }

                $codes = $this->inventory->applyErrors(array_fill(0, count($rows), null), $errors, 'variants');

                foreach ($rows as $index => $row) {
                    $results[] = ($codes[$index] ?? null) === null ? PushItemResult::ok($row['key']) : PushItemResult::rejected($row['key'], (string) $codes[$index]);
                }
            }
        }

        return new PushResult($results);
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        return $this->publisher->upsert($access, $items);
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array
    {
        return [];
    }

    public function listWebhooks(ConnectionAccess $access): array
    {
        return [];
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void {}

    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice
    {
        return null;
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        return null;
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        return new RemoteOrderPage([]);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array{productId: string, inventoryItemId: string, tracked: bool}>
     */
    private function variants(ConnectionAccess $access, array $ids): array
    {
        $nodes = $this->client->execute($access, self::VARIANTS, ['ids' => $ids])['nodes'] ?? null;

        if (! is_array($nodes)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $variants = [];

        foreach ($nodes as $node) {
            if ($node === null || $node === []) {
                continue;
            }

            $id = is_array($node) ? ($node['id'] ?? null) : null;
            $product = is_array($node) && is_array($node['product'] ?? null) ? ($node['product']['id'] ?? null) : null;
            $item = is_array($node) && is_array($node['inventoryItem'] ?? null) ? $node['inventoryItem'] : [];

            if (! ShopifyInventory::isGid($id, 'ProductVariant') || ! ShopifyInventory::isGid($product, 'Product') || ! ShopifyInventory::isGid($item['id'] ?? null, 'InventoryItem')) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $variants[(string) $id] = ['productId' => (string) $product, 'inventoryItemId' => (string) $item['id'], 'tracked' => ($item['tracked'] ?? false) === true];
        }

        return $variants;
    }

    private function product(mixed $node, string $currency): RemoteProduct
    {
        $id = is_array($node) ? ($node['id'] ?? null) : null;
        $product = is_array($node) && is_array($node['product'] ?? null) ? $node['product'] : null;
        $title = $product === null ? null : ($product['title'] ?? null);

        if (! ShopifyInventory::isGid($id, 'ProductVariant') || $product === null || ! ShopifyInventory::isGid($product['id'] ?? null, 'Product') || ! is_string($title)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $variantTitle = $node['title'] ?? null;
        $sku = $node['sku'] ?? null;
        $barcode = $node['barcode'] ?? null;
        $quantity = $node['inventoryQuantity'] ?? null;
        $tracked = is_array($node['inventoryItem'] ?? null) && ($node['inventoryItem']['tracked'] ?? false) === true;
        $key = is_array($product['metafield'] ?? null) ? ($product['metafield']['value'] ?? null) : null;

        return new RemoteProduct(
            externalId: (string) $id,
            externalParentId: (string) $product['id'],
            sku: is_string($sku) && $sku !== '' ? $sku : null,
            name: is_string($variantTitle) && $variantTitle !== '' && $variantTitle !== 'Default Title' ? $title.' - '.$variantTitle : $title,
            stockManaged: $tracked,
            stockQuantity: $tracked && is_int($quantity) ? (string) $quantity : null,
            priceMinor: ShopifyMoney::minor($node['price'] ?? null, $currency),
            barcode: is_string($barcode) && $barcode !== '' ? $barcode : null,
            publishKey: is_string($key) && $key !== '' ? $key : null,
        );
    }
}
