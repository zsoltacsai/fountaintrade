<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop;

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
use FountainTrade\ChannelsPrestaShop\Http\PrestaShopClient;
use SensitiveParameter;

final readonly class PrestaShopConnector implements ChannelConnector, RequiresFeature
{
    public const string FLAG = 'channels.prestashop';

    public const string KEY = 'prestashop';

    public const string MINIMUM_VERSION = '1.7';

    private const int BATCH_SIZE = 50;

    private PrestaShopStore $store;

    private PrestaShopProductPublisher $publisher;

    public function __construct(private PrestaShopClient $client)
    {
        $this->store = new PrestaShopStore($client);
        $this->publisher = new PrestaShopProductPublisher($client, $this->store);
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
            priceBasis: PriceBasis::Net,
            integerStock: true,
            signatureHasTimestamp: false,
            signatureHasNonce: false,
            providesRevision: false,
            storesMetadata: true,
            searchesMetadata: false,
            credentialFields: ['api_key'],
        );
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        $settings = $this->store->settings($access);
        $version = $settings['version'];

        if ($version !== null && preg_match('/^\d+(\.\d+)*/', $version) === 1 && version_compare($version, self::MINIMUM_VERSION, '<')) {
            throw ConnectorFailure::of(ConnectorFailureReason::UnsupportedVersion);
        }

        return new StoreProfile(
            name: $settings['name'] ?? $access->host(),
            url: 'https://'.$access->host(),
            currencyCode: $this->store->currencyCode($access, $settings['currencyId']),
            pricesIncludeTax: false,
            platformVersion: $version,
        );
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        $limit = max(1, min($limit, self::BATCH_SIZE));
        $offset = $cursor !== null && ctype_digit($cursor) ? (int) $cursor : 0;
        $currency = $this->store->currencyCode($access, $this->store->settings($access)['currencyId']);

        $rows = $this->client->json($access, 'products', [
            'display' => '[id,reference,ean13,price,name,supplier_reference]',
            'limit' => $offset.','.$limit,
            'sort' => '[id_ASC]',
        ])->json['products'] ?? [];

        if (! is_array($rows)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $ids = [];

        foreach ($rows as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $ids[] = is_int($id) ? (string) $id : $id;
        }

        $stock = $this->stockOf($access, $ids);
        $items = [];

        foreach ($rows as $row) {
            $items[] = $this->product($row, $currency, $stock);
        }

        return new RemoteProductPage($items, count($rows) === $limit ? (string) ($offset + $limit) : null);
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];
        $valid = [];

        foreach ($items as $item) {
            if (! PrestaShopStore::isId($item->externalId)) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_external_id');
            } elseif (preg_match('/^\d{1,9}$/', $item->quantity) !== 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_quantity');
            } else {
                $valid[] = $item;
            }
        }

        foreach (array_chunk($valid, self::BATCH_SIZE) as $chunk) {
            $stockIds = $this->store->stockRowIds($access, array_map(static fn ($item): string => $item->externalId, $chunk));

            foreach ($chunk as $item) {
                $results[] = isset($stockIds[$item->externalId])
                    ? $this->store->writeQuantity($access, $item->externalId, $stockIds[$item->externalId], (int) $item->quantity)
                    : PushItemResult::rejected($item->externalId, 'remote_missing');
            }
        }

        return new PushResult($results);
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];

        foreach ($items as $item) {
            $amount = $item->amountMinor < 1 ? null : PrestaShopMoney::amount($item->amountMinor, $item->currencyCode);

            if (! PrestaShopStore::isId($item->externalId)) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_external_id');
            } elseif ($amount === null || $item->basis !== PriceBasis::Net) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_price');
            } else {
                $results[] = $this->store->writePrice($access, $item->externalId, $amount);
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
     * @param  list<mixed>  $ids
     * @return array<string, string>
     */
    private function stockOf(ConnectionAccess $access, array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (mixed $id): bool => PrestaShopStore::isId($id)));

        if ($ids === []) {
            return [];
        }

        $rows = $this->client->json($access, 'stock_availables', [
            'display' => '[id_product,quantity]',
            'filter[id_product]' => '['.implode('|', $ids).']',
            'filter[id_product_attribute]' => '[0]',
        ])->json['stock_availables'] ?? [];

        $stock = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $product = is_array($row) ? ($row['id_product'] ?? null) : null;
            $quantity = is_array($row) ? ($row['quantity'] ?? null) : null;
            $product = is_int($product) ? (string) $product : $product;

            if (PrestaShopStore::isId($product) && (is_int($quantity) || (is_string($quantity) && preg_match('/^-?\d+$/', $quantity) === 1))) {
                $stock[(string) $product] = (string) max(0, (int) $quantity);
            }
        }

        return $stock;
    }

    /**
     * @param  array<string, string>  $stock
     */
    private function product(mixed $row, string $currency, array $stock): RemoteProduct
    {
        $id = is_array($row) ? ($row['id'] ?? null) : null;
        $id = is_int($id) ? (string) $id : $id;

        if (! PrestaShopStore::isId($id) || ! is_array($row)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $reference = $row['reference'] ?? null;
        $ean = $row['ean13'] ?? null;
        $key = $row['supplier_reference'] ?? null;

        return new RemoteProduct(
            externalId: (string) $id,
            externalParentId: null,
            sku: is_string($reference) && $reference !== '' ? $reference : null,
            name: $this->localized($row['name'] ?? null) ?? (string) $id,
            stockManaged: isset($stock[(string) $id]),
            stockQuantity: $stock[(string) $id] ?? null,
            priceMinor: PrestaShopMoney::minor($row['price'] ?? null, $currency),
            barcode: is_string($ean) && $ean !== '' ? $ean : null,
            publishKey: is_string($key) && $key !== '' ? $key : null,
        );
    }

    private function localized(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value === '' ? null : $value;
        }

        $first = is_array($value) ? ($value[0] ?? null) : null;
        $text = is_array($first) ? ($first['value'] ?? null) : null;

        return is_string($text) && $text !== '' ? $text : null;
    }
}
