<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\ChannelsShopify\Http\ShopifyClient;

final readonly class ShopifyProductPublisher
{
    public const string METAFIELD_NAMESPACE = 'fountaintrade';

    public const string METAFIELD_KEY = 'publish_key';

    private const int TITLE_LIMIT = 255;

    private const int DESCRIPTION_LIMIT = 40000;

    private const string LOOKUP = 'query($query: String!) { productVariants(first: 5, query: $query) { nodes { id sku product { id metafield(namespace: "fountaintrade", key: "publish_key") { value } } inventoryItem { id } } } }';

    private const string CREATE = 'mutation($input: ProductSetInput!) { productSet(input: $input, synchronous: true) { product { id variants(first: 1) { nodes { id } } } userErrors { field message code } } }';

    private const string UPDATE = 'mutation($product: ProductUpdateInput!) { productUpdate(product: $product) { userErrors { field message code } } }';

    private const string PRICE = 'mutation($productId: ID!, $variants: [ProductVariantsBulkInput!]!) { productVariantsBulkUpdate(productId: $productId, variants: $variants) { userErrors { field message code } } }';

    public function __construct(private ShopifyClient $client, private ShopifyInventory $inventory) {}

    /**
     * @param  list<OutboundProduct>  $items
     */
    public function upsert(ConnectionAccess $access, array $items): PushResult
    {
        return new PushResult(array_map(fn (OutboundProduct $item): PushItemResult => $this->publish($access, $item), $items));
    }

    public static function livePublishAllowed(): bool
    {
        return config('channels-shopify.live_publish') === true;
    }

    private function publish(ConnectionAccess $access, OutboundProduct $item): PushItemResult
    {
        if (! $item->draft && ! self::livePublishAllowed()) {
            return PushItemResult::rejected($item->publishKey, 'live_publish_not_allowed');
        }

        $sku = trim($item->sku);
        $title = trim(mb_substr(trim($item->name), 0, self::TITLE_LIMIT));
        $amount = $item->priceMinor === null || $item->priceMinor < 1 ? null : ShopifyMoney::amount($item->priceMinor, $item->currencyCode);

        if ($sku === '' || mb_strlen($sku) > 255 || $title === '' || $amount === null || mb_strlen($item->publishKey) > 128 || ($item->stockQuantity !== null && preg_match('/^\d{1,9}$/', $item->stockQuantity) !== 1)) {
            return PushItemResult::rejected($item->publishKey, 'invalid_product');
        }

        $held = $this->variantsWithSku($access, $sku);

        if (count($held) > 1) {
            return PushItemResult::rejected($item->publishKey, 'sku_ambiguous');
        }

        if (count($held) === 1) {
            return $held[0]['publishKey'] === $item->publishKey
                ? $this->update($access, $item, $held[0], $title, $amount)
                : PushItemResult::rejected($item->publishKey, 'sku_taken');
        }

        return $this->create($access, $item, $sku, $title, $amount);
    }

    private function create(ConnectionAccess $access, OutboundProduct $item, string $sku, string $title, string $amount): PushItemResult
    {
        $variant = [
            'optionValues' => [['optionName' => 'Title', 'name' => 'Default Title']],
            'sku' => $sku,
            'price' => $amount,
            'inventoryItem' => ['tracked' => true],
        ];

        if ($item->stockQuantity !== null) {
            $variant['inventoryQuantities'] = [['locationId' => $this->inventory->locationId($access), 'name' => 'available', 'quantity' => (int) $item->stockQuantity]];
        }

        $input = [
            'title' => $title,
            'descriptionHtml' => $this->description($item),
            'status' => $item->draft ? 'DRAFT' : 'ACTIVE',
            'productOptions' => [['name' => 'Title', 'position' => 1, 'values' => [['name' => 'Default Title']]]],
            'variants' => [$variant],
            'metafields' => [['namespace' => self::METAFIELD_NAMESPACE, 'key' => self::METAFIELD_KEY, 'type' => 'single_line_text_field', 'value' => $item->publishKey]],
        ];

        if ($item->image !== null && $item->image->expiresAt->isFuture()) {
            $input['files'] = [['originalSource' => $item->image->url, 'contentType' => 'IMAGE']];
        }

        $payload = $this->client->execute($access, self::CREATE, ['input' => $input])['productSet'] ?? null;
        $errors = is_array($payload) ? ($payload['userErrors'] ?? null) : null;

        if (! is_array($errors)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        if ($errors !== []) {
            return PushItemResult::rejected($item->publishKey, $this->firstCode($errors));
        }

        $product = is_array($payload['product'] ?? null) ? $payload['product'] : [];
        $variants = is_array($product['variants'] ?? null) ? ($product['variants']['nodes'] ?? null) : null;
        $first = is_array($variants) ? ($variants[0] ?? null) : null;
        $id = is_array($first) ? ($first['id'] ?? null) : null;

        if (! ShopifyInventory::isGid($id, 'ProductVariant')) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return PushItemResult::ok($item->publishKey, (string) $id);
    }

    /**
     * @param  array{variantId: string, productId: string, inventoryItemId: string|null, publishKey: string|null}  $held
     */
    private function update(ConnectionAccess $access, OutboundProduct $item, array $held, string $title, string $amount): PushItemResult
    {
        $product = $this->client->execute($access, self::UPDATE, ['product' => ['id' => $held['productId'], 'title' => $title, 'descriptionHtml' => $this->description($item)]])['productUpdate'] ?? null;
        $failed = $this->failureCode($product);

        if ($failed !== null) {
            return PushItemResult::rejected($item->publishKey, $failed);
        }

        $price = $this->client->execute($access, self::PRICE, ['productId' => $held['productId'], 'variants' => [['id' => $held['variantId'], 'price' => $amount]]])['productVariantsBulkUpdate'] ?? null;
        $failed = $this->failureCode($price);

        if ($failed !== null) {
            return PushItemResult::rejected($item->publishKey, $failed);
        }

        if ($item->stockQuantity !== null && $held['inventoryItemId'] !== null) {
            $code = $this->inventory->set($access, $this->inventory->locationId($access), [['inventoryItemId' => $held['inventoryItemId'], 'quantity' => (int) $item->stockQuantity]])[0] ?? null;

            if ($code !== null) {
                return PushItemResult::rejected($item->publishKey, $code);
            }
        }

        return PushItemResult::ok($item->publishKey, $held['variantId']);
    }

    /**
     * @return list<array{variantId: string, productId: string, inventoryItemId: string|null, publishKey: string|null}>
     */
    private function variantsWithSku(ConnectionAccess $access, string $sku): array
    {
        $nodes = $this->client->execute($access, self::LOOKUP, ['query' => 'sku:"'.addcslashes($sku, '"\\').'"'])['productVariants'] ?? null;
        $nodes = is_array($nodes) ? ($nodes['nodes'] ?? null) : null;

        if (! is_array($nodes)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $held = [];

        foreach ($nodes as $node) {
            $id = is_array($node) ? ($node['id'] ?? null) : null;
            $product = is_array($node) && is_array($node['product'] ?? null) ? $node['product'] : null;
            $productId = $product === null ? null : ($product['id'] ?? null);

            if (! ShopifyInventory::isGid($id, 'ProductVariant') || ! ShopifyInventory::isGid($productId, 'Product')) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            if (($node['sku'] ?? null) !== $sku) {
                continue;
            }

            $key = is_array($product['metafield'] ?? null) ? ($product['metafield']['value'] ?? null) : null;
            $inventoryItem = is_array($node['inventoryItem'] ?? null) ? ($node['inventoryItem']['id'] ?? null) : null;
            $held[] = [
                'variantId' => (string) $id,
                'productId' => (string) $productId,
                'inventoryItemId' => ShopifyInventory::isGid($inventoryItem, 'InventoryItem') ? (string) $inventoryItem : null,
                'publishKey' => is_string($key) && $key !== '' ? $key : null,
            ];
        }

        return $held;
    }

    private function failureCode(mixed $payload): ?string
    {
        $errors = is_array($payload) ? ($payload['userErrors'] ?? null) : null;

        if (! is_array($errors)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return $errors === [] ? null : $this->firstCode($errors);
    }

    /**
     * @param  array<mixed>  $errors
     */
    private function firstCode(array $errors): string
    {
        $first = $errors[0] ?? null;

        return is_array($first) ? $this->inventory->errorCode($first) : 'user_error';
    }

    private function description(OutboundProduct $item): string
    {
        $text = trim(strip_tags((string) $item->description));

        return '<p>'.htmlspecialchars(mb_substr($text === '' ? $item->name : $text, 0, self::DESCRIPTION_LIMIT), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>';
    }
}
