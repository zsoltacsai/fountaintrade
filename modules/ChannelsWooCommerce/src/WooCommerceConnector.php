<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\AuthorizeLinkConnector;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\RemoteWebhook;
use FountainTrade\Channels\Contracts\StoreProfile;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use FountainTrade\Core\Contracts\Money\Currency;
use SensitiveParameter;
use Throwable;

final readonly class WooCommerceConnector implements AuthorizeLinkConnector, ChannelConnector
{
    public const string KEY = 'woocommerce';

    public const string MINIMUM_VERSION = '3.5';

    private const int BATCH_SIZE = 100;

    private const array WEBHOOK_TOPICS = ['order.created', 'order.updated', 'order.deleted'];

    private const int MAX_VARIATION_PAGES = 20;

    private const int SKU_LOOKUP_LIMIT = 5;

    private const string PUBLISH_META_KEY = '_ft_publish_key';

    public function __construct(private WooCommerceClient $client, private OrderMapper $orders = new OrderMapper) {}

    public function authorizeUrl(string $baseUrl, #[SensitiveParameter] string $pairingToken, string $callbackUrl, string $returnUrl): string
    {
        return rtrim($baseUrl, '/').'/wc-auth/v1/authorize?'.http_build_query([
            'app_name' => 'Vendolum',
            'scope' => 'read_write',
            'user_id' => $pairingToken,
            'return_url' => $returnUrl,
            'callback_url' => $callbackUrl,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function credentialsFromCallback(#[SensitiveParameter] array $payload): ?array
    {
        $key = $payload['consumer_key'] ?? null;
        $secret = $payload['consumer_secret'] ?? null;

        if (! is_string($key) || ! is_string($secret) || ($payload['key_permissions'] ?? null) !== 'read_write') {
            return null;
        }

        if (preg_match('/^ck_[A-Za-z0-9]{16,100}$/', $key) !== 1 || preg_match('/^cs_[A-Za-z0-9]{16,100}$/', $secret) !== 1) {
            return null;
        }

        return ['consumer_key' => $key, 'consumer_secret' => $secret];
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
            supportsWebhooks: true,
            priceBasis: PriceBasis::StoreDeclared,
            integerStock: true,
            signatureHasTimestamp: false,
            signatureHasNonce: false,
            providesRevision: false,
            storesMetadata: true,
            searchesMetadata: false,
            credentialFields: ['consumer_key', 'consumer_secret'],
        );
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        $status = $this->client->get($access, 'system_status')->body;
        $environment = is_array($status['environment'] ?? null) ? $status['environment'] : [];
        $version = $this->text($environment['version'] ?? null);

        if ($version === null || preg_match('/^\d+(\.\d+)*/', $version) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        if (version_compare($version, self::MINIMUM_VERSION, '<')) {
            throw ConnectorFailure::of(ConnectorFailureReason::UnsupportedVersion);
        }

        $currency = $this->settingValue($access, 'general/woocommerce_currency');

        if ($currency === null || preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $includesTax = $this->settingValue($access, 'tax/woocommerce_prices_include_tax');
        $home = $this->text($environment['home_url'] ?? null) ?? 'https://'.$access->host();
        $host = parse_url($home, PHP_URL_HOST);

        return new StoreProfile(
            name: is_string($host) && $host !== '' ? $host : $access->host(),
            url: $home,
            currencyCode: strtoupper($currency),
            pricesIncludeTax: match ($includesTax) {
                'yes' => true,
                'no' => false,
                default => null,
            },
            platformVersion: $version,
        );
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        $position = $this->readCursor($cursor);
        $decimals = $position['decimals'] ?? $this->priceDecimals($access);
        $limit = max(1, min($limit, self::BATCH_SIZE));
        $perPage = $position['perPage'] ?? $limit;
        $page = $position['page'];

        $response = $this->client->get($access, 'products', ['per_page' => $perPage, 'page' => $page, 'orderby' => 'id', 'order' => 'asc']);
        $rows = array_values($response->body);
        $items = [];
        $row = $position['row'];
        $variationPage = $position['variationPage'];
        $variationOffset = $position['variationOffset'];

        for ($count = count($rows); $row < $count; $row++) {
            $data = $rows[$row];

            if (! is_array($data) || ! isset($data['id'])) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $parent = $this->product($data, null, $decimals);

            if ($variationPage === 0) {
                if (count($items) >= $limit) {
                    return $this->partial($page, $decimals, $perPage, $row, 0, 0, $items);
                }

                $items[] = $parent;
                $variationPage = 1;
            }

            if (($data['type'] ?? null) === 'variable') {
                while (true) {
                    $variations = $this->client->get($access, 'products/'.rawurlencode($parent->externalId).'/variations', ['per_page' => self::BATCH_SIZE, 'page' => $variationPage]);
                    $body = array_values($variations->body);

                    for ($index = $variationOffset, $total = count($body); $index < $total; $index++) {
                        if (! is_array($body[$index]) || ! isset($body[$index]['id'])) {
                            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
                        }

                        if (count($items) >= $limit) {
                            return $this->partial($page, $decimals, $perPage, $row, $variationPage, $index, $items);
                        }

                        $items[] = $this->product($body[$index], $parent->externalId, $decimals);
                    }

                    $more = $variations->totalPages === null ? count($body) === self::BATCH_SIZE : $variationPage < $variations->totalPages;

                    if (! $more) {
                        break;
                    }

                    if ($variationPage >= self::MAX_VARIATION_PAGES) {
                        throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
                    }

                    $variationPage++;
                    $variationOffset = 0;
                }
            }

            $variationPage = 0;
            $variationOffset = 0;
        }

        $hasMore = $response->totalPages !== null ? $page < $response->totalPages : count($rows) === $perPage;

        return new RemoteProductPage($items, $hasMore ? ($page + 1).':'.$decimals : null);
    }

    /**
     * @param  list<RemoteProduct>  $items
     */
    private function partial(int $page, int $decimals, int $perPage, int $row, int $variationPage, int $variationOffset, array $items): RemoteProductPage
    {
        return new RemoteProductPage($items, implode(':', [$page, $decimals, $perPage, $row, $variationPage, $variationOffset]));
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        if (count($items) > self::BATCH_SIZE) {
            throw InvalidChannelOperation::because('batch_too_large');
        }

        $results = [];
        $groups = [];

        foreach ($items as $item) {
            if (preg_match('/^\d{1,9}$/', $item->quantity) !== 1 || preg_match('/^\d+$/', $item->externalId) !== 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_quantity');

                continue;
            }

            $groups[$item->externalParentId ?? ''][] = ['id' => (int) $item->externalId, 'stock_quantity' => (int) $item->quantity];
        }

        foreach ($groups as $parent => $updates) {
            $path = $parent === '' ? 'products/batch' : 'products/'.rawurlencode((string) $parent).'/variations/batch';
            $body = $this->client->post($access, $path, ['update' => $updates])->body;
            $rows = is_array($body['update'] ?? null) ? $body['update'] : [];
            $answered = [];

            foreach ($rows as $row) {
                if (! is_array($row) || ! is_scalar($row['id'] ?? null)) {
                    continue;
                }

                $id = (string) $row['id'];
                $answered[(int) $id] = true;
                $results[] = $this->stockResult($id, $row);
            }

            foreach ($updates as $update) {
                if (! isset($answered[$update['id']])) {
                    $results[] = PushItemResult::retryable((string) $update['id'], 'no_result');
                }
            }
        }

        return new PushResult($results);
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function stockResult(string $id, array $row): PushItemResult
    {
        $error = $row['error'] ?? null;

        if (is_array($error)) {
            $code = is_string($error['code'] ?? null) ? $error['code'] : '';

            return PushItemResult::rejected($id, str_ends_with($code, '_invalid_id') ? 'remote_missing' : 'rejected');
        }

        if (($row['manage_stock'] ?? null) === false || ! array_key_exists('stock_quantity', $row) || $row['stock_quantity'] === null) {
            return PushItemResult::rejected($id, 'stock_not_managed');
        }

        return PushItemResult::ok($id);
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        if (count($items) > self::BATCH_SIZE) {
            throw InvalidChannelOperation::because('batch_too_large');
        }

        $results = [];
        $groups = [];

        foreach ($items as $item) {
            $price = $this->priceText($item);

            if ($price === null || preg_match('/^\d+$/', $item->externalId) !== 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_price');

                continue;
            }

            $groups[$item->externalParentId ?? ''][] = ['id' => (int) $item->externalId, 'regular_price' => $price];
        }

        foreach ($groups as $parent => $updates) {
            $path = $parent === '' ? 'products/batch' : 'products/'.rawurlencode((string) $parent).'/variations/batch';
            $body = $this->client->post($access, $path, ['update' => $updates])->body;
            $rows = is_array($body['update'] ?? null) ? $body['update'] : [];
            $answered = [];

            foreach ($rows as $row) {
                if (! is_array($row) || ! is_scalar($row['id'] ?? null)) {
                    continue;
                }

                $id = (string) $row['id'];
                $answered[(int) $id] = true;
                $error = $row['error'] ?? null;

                if (is_array($error)) {
                    $code = is_string($error['code'] ?? null) ? $error['code'] : '';
                    $results[] = PushItemResult::rejected($id, str_ends_with($code, '_invalid_id') ? 'remote_missing' : 'rejected');

                    continue;
                }

                $results[] = PushItemResult::ok($id);
            }

            foreach ($updates as $update) {
                if (! isset($answered[$update['id']])) {
                    $results[] = PushItemResult::retryable((string) $update['id'], 'no_result');
                }
            }
        }

        return new PushResult($results);
    }

    private function priceText(OutboundPrice $item): ?string
    {
        if ($item->amountMinor < 0 || $item->amountMinor > 999_999_999_999_999 || preg_match('/^[A-Z]{3}$/', $item->currencyCode) !== 1) {
            return null;
        }

        try {
            return (string) BigDecimal::ofUnscaledValue($item->amountMinor, Currency::of($item->currencyCode)->fractionDigits);
        } catch (Throwable) {
            return null;
        }
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        if (count($items) > self::BATCH_SIZE) {
            throw InvalidChannelOperation::because('batch_too_large');
        }

        $results = [];
        $create = [];
        $update = [];

        foreach ($items as $item) {
            $fields = $this->productFields($item);

            if ($fields === null || ($item->externalId !== null && preg_match('/^\d{1,12}$/', $item->externalId) !== 1)) {
                $results[] = PushItemResult::rejected($item->publishKey, 'invalid_product');

                continue;
            }

            if ($item->externalId !== null) {
                $update[] = ['key' => $item->publishKey, 'row' => ['id' => (int) $item->externalId, ...$fields]];

                continue;
            }

            $held = $this->productsBySku($access, $item->sku);

            if (count($held) > 1) {
                $results[] = PushItemResult::rejected($item->publishKey, 'sku_ambiguous');
            } elseif (count($held) === 1) {
                $results[] = $this->publishKeyOf($held[0]) === $item->publishKey && is_scalar($held[0]['id'] ?? null)
                    ? PushItemResult::ok($item->publishKey, (string) $held[0]['id'])
                    : PushItemResult::rejected($item->publishKey, 'sku_taken');
            } else {
                $create[] = ['key' => $item->publishKey, 'row' => [
                    ...$fields,
                    'type' => 'simple',
                    'status' => $item->draft ? 'draft' : 'publish',
                    'meta_data' => [['key' => self::PUBLISH_META_KEY, 'value' => $item->publishKey]],
                    ...($item->image !== null && $item->image->expiresAt->isFuture() ? ['images' => [['src' => $item->image->url]]] : []),
                ]];
            }
        }

        if ($create === [] && $update === []) {
            return new PushResult($results);
        }

        $payload = [];

        if ($create !== []) {
            $payload['create'] = array_column($create, 'row');
        }

        if ($update !== []) {
            $payload['update'] = array_column($update, 'row');
        }

        $body = $this->client->post($access, 'products/batch', $payload)->body;

        return new PushResult([
            ...$results,
            ...$this->batchResults($create, $body['create'] ?? null, true),
            ...$this->batchResults($update, $body['update'] ?? null, false),
        ]);
    }

    /**
     * @param  list<array{key: string, row: array<string, mixed>}>  $entries
     * @return list<PushItemResult>
     */
    private function batchResults(array $entries, mixed $rows, bool $creating): array
    {
        $rows = is_array($rows) ? array_values($rows) : [];
        $results = [];

        foreach ($entries as $index => $entry) {
            $row = $rows[$index] ?? null;

            if (! is_array($row)) {
                $results[] = PushItemResult::retryable($entry['key'], 'no_result');

                continue;
            }

            $error = $row['error'] ?? null;

            if (is_array($error)) {
                $code = is_string($error['code'] ?? null) ? $error['code'] : '';
                $results[] = PushItemResult::rejected($entry['key'], match (true) {
                    str_contains($code, 'invalid_sku') => $creating ? 'sku_taken' : 'sku_conflict',
                    str_contains($code, 'image') => 'image_rejected',
                    str_ends_with($code, '_invalid_id') => 'remote_missing',
                    default => 'rejected',
                });

                continue;
            }

            $id = $row['id'] ?? null;
            $results[] = is_scalar($id) && preg_match('/^\d{1,12}$/', (string) $id) === 1
                ? PushItemResult::ok($entry['key'], (string) $id)
                : PushItemResult::retryable($entry['key'], 'no_result');
        }

        return $results;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function productFields(OutboundProduct $item): ?array
    {
        if ($item->sku === '' || $item->name === '' || mb_strlen($item->sku) > 190 || mb_strlen($item->name) > 255) {
            return null;
        }

        $fields = ['name' => $item->name, 'sku' => $item->sku];

        if ($item->description !== null) {
            $fields['description'] = $item->description;
        }

        if ($item->priceMinor !== null) {
            $price = $this->minorText($item->priceMinor, $item->currencyCode);

            if ($price === null) {
                return null;
            }

            $fields['regular_price'] = $price;
        }

        if ($item->stockQuantity !== null) {
            if (preg_match('/^\d{1,9}$/', $item->stockQuantity) !== 1) {
                return null;
            }

            $fields['manage_stock'] = true;
            $fields['stock_quantity'] = (int) $item->stockQuantity;
        }

        return $fields;
    }

    private function minorText(int $minor, string $currency): ?string
    {
        if ($minor < 0 || $minor > 999_999_999_999_999 || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return null;
        }

        try {
            return (string) BigDecimal::ofUnscaledValue($minor, Currency::of($currency)->fractionDigits);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function productsBySku(ConnectionAccess $access, string $sku): array
    {
        $rows = $this->client->get($access, 'products', ['sku' => $sku, 'per_page' => self::SKU_LOOKUP_LIMIT])->body;

        return array_values(array_filter($rows, static fn (mixed $row): bool => is_array($row)));
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function publishKeyOf(array $row): ?string
    {
        foreach (is_array($row['meta_data'] ?? null) ? $row['meta_data'] : [] as $meta) {
            if (is_array($meta) && ($meta['key'] ?? null) === self::PUBLISH_META_KEY && is_string($meta['value'] ?? null)) {
                return $meta['value'];
            }
        }

        return null;
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array
    {
        $registered = [];

        try {
            foreach (self::WEBHOOK_TOPICS as $topic) {
                $body = $this->client->post($access, 'webhooks', [
                    'name' => 'Vendolum '.$topic,
                    'topic' => $topic,
                    'delivery_url' => $callbackUrl,
                    'secret' => $secret,
                    'status' => 'active',
                ])->body;

                if (! is_scalar($body['id'] ?? null) || preg_match('/^\d{1,12}$/', (string) $body['id']) !== 1) {
                    throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
                }

                $registered[] = new RemoteWebhook((string) $body['id'], $topic, ($body['status'] ?? null) === 'active');
            }
        } catch (ConnectorFailure $failure) {
            $this->removeQuietly($access, $registered);

            throw $failure;
        }

        return $registered;
    }

    public function listWebhooks(ConnectionAccess $access): array
    {
        $hooks = [];

        foreach (array_values($this->client->get($access, 'webhooks', ['per_page' => self::BATCH_SIZE, 'status' => 'all', 'orderby' => 'id', 'order' => 'asc'])->body) as $row) {
            if (! is_array($row) || ! is_scalar($row['id'] ?? null) || preg_match('/^\d{1,12}$/', (string) $row['id']) !== 1 || ! is_string($row['topic'] ?? null)) {
                continue;
            }

            $hooks[] = new RemoteWebhook((string) $row['id'], $row['topic'], ($row['status'] ?? null) === 'active', is_string($row['delivery_url'] ?? null) ? $row['delivery_url'] : null);
        }

        return $hooks;
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void
    {
        $failure = null;

        foreach ($externalIds as $externalId) {
            if (preg_match('/^\d{1,12}$/', $externalId) !== 1) {
                continue;
            }

            try {
                $this->client->delete($access, 'webhooks/'.$externalId, ['force' => 'true']);
            } catch (ConnectorFailure $exception) {
                if ($exception->reason !== ConnectorFailureReason::NotFound) {
                    $failure ??= $exception;
                }
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = $value;
        }

        $signature = $normalized['x-wc-webhook-signature'] ?? '';
        $valid = false;

        foreach ($secrets as $secret) {
            if ($signature !== '' && hash_equals(base64_encode(hash_hmac('sha256', $rawBody, $secret, true)), $signature)) {
                $valid = true;
            }
        }

        if (! $valid) {
            return null;
        }

        $payload = json_decode($rawBody, true, 16);

        if (! is_array($payload) || ! is_scalar($payload['id'] ?? null) || preg_match('/^\d{1,12}$/', (string) $payload['id']) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $topic = $normalized['x-wc-webhook-topic'] ?? '';
        $resource = $normalized['x-wc-webhook-resource'] ?? '';
        $externalId = (string) $payload['id'];
        $bodyHash = hash('sha256', $rawBody);
        $deliveryId = $normalized['x-wc-webhook-delivery-id'] ?? '';

        return new InboundNotice($deliveryId !== '' ? $deliveryId : hash('sha256', $topic.'|'.$resource.'|'.$externalId.'|'.$bodyHash), $topic, $resource, $externalId, $bodyHash);
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        if (preg_match('/^[1-9]\d{0,11}$/', $externalId) !== 1) {
            return null;
        }

        try {
            $response = $this->client->get($access, 'orders/'.$externalId);
        } catch (ConnectorFailure $failure) {
            if ($failure->reason === ConnectorFailureReason::NotFound) {
                return null;
            }

            throw $failure;
        }

        return $this->orders->map($response->body);
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        if ($cursor !== null && preg_match('/^[1-9]\d{0,4}$/', $cursor) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $page = $cursor === null ? 1 : (int) $cursor;
        $response = $this->client->get($access, 'orders', [
            'modified_after' => $since->utc()->format('Y-m-d\TH:i:s'),
            'dates_are_gmt' => 'true',
            'orderby' => 'modified',
            'order' => 'asc',
            'status' => 'any',
            'per_page' => max(1, min($limit, self::BATCH_SIZE)),
            'page' => $page,
        ]);

        $items = [];

        foreach ($response->body as $row) {
            if (! is_array($row)) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $items[] = $this->orders->map($row);
        }

        return new RemoteOrderPage($items, $response->totalPages !== null && $page < $response->totalPages ? (string) ($page + 1) : null);
    }

    /**
     * @param  list<RemoteWebhook>  $hooks
     */
    private function removeQuietly(ConnectionAccess $access, array $hooks): void
    {
        try {
            $this->removeWebhooks($access, array_map(static fn (RemoteWebhook $hook): string => $hook->externalId, $hooks));
        } catch (ConnectorFailure) {
            return;
        }
    }

    private function settingValue(ConnectionAccess $access, string $path): ?string
    {
        return $this->text($this->client->get($access, 'settings/'.$path)->body['value'] ?? null);
    }

    private function priceDecimals(ConnectionAccess $access): int
    {
        $value = $this->settingValue($access, 'general/woocommerce_price_num_decimals');

        if ($value === null || ! ctype_digit($value) || (int) $value > 8) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return (int) $value;
    }

    /**
     * @return array{page: int, decimals: ?int, perPage: ?int, row: int, variationPage: int, variationOffset: int}
     */
    private function readCursor(?string $cursor): array
    {
        $start = ['page' => 1, 'decimals' => null, 'perPage' => null, 'row' => 0, 'variationPage' => 0, 'variationOffset' => 0];

        if ($cursor === null || $cursor === '') {
            return $start;
        }

        if (preg_match('/^(\d{1,6}):(\d)(?::(\d{1,3}):(\d{1,3}):(\d{1,2}):(\d{1,3}))?$/', $cursor, $matches) !== 1 || (int) $matches[1] < 1) {
            throw InvalidChannelOperation::because('invalid_cursor');
        }

        $position = ['page' => (int) $matches[1], 'decimals' => (int) $matches[2]] + $start;

        if (count($matches) === 7) {
            [, , , $perPage, $row, $variationPage, $variationOffset] = $matches;
            $position['perPage'] = (int) $perPage;
            $position['row'] = (int) $row;
            $position['variationPage'] = (int) $variationPage;
            $position['variationOffset'] = (int) $variationOffset;

            if ($position['perPage'] < 1 || $position['perPage'] > self::BATCH_SIZE || $position['row'] >= $position['perPage'] || $position['variationPage'] > self::MAX_VARIATION_PAGES || $position['variationOffset'] >= self::BATCH_SIZE) {
                throw InvalidChannelOperation::because('invalid_cursor');
            }
        }

        return $position;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function product(array $row, ?string $parentId, int $decimals): RemoteProduct
    {
        $id = $this->text($row['id'] ?? null);
        $name = $this->text($row['name'] ?? null);
        $sku = $this->text($row['sku'] ?? null);
        $managed = ($row['manage_stock'] ?? false) === true;
        $quantity = $managed && isset($row['stock_quantity']) && is_numeric($row['stock_quantity']) ? (string) $row['stock_quantity'] : null;

        if ($id === null || ! ctype_digit($id)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return new RemoteProduct(
            externalId: $id,
            externalParentId: $parentId,
            sku: $sku === '' ? null : $sku,
            name: $name ?? ($sku ?? $id),
            stockManaged: $managed,
            stockQuantity: $quantity,
            priceMinor: $this->minor($this->text($row['regular_price'] ?? null), $decimals),
        );
    }

    private function minor(?string $price, int $decimals): ?int
    {
        if ($price === null || $price === '' || preg_match('/^\d+(\.\d+)?$/', $price) !== 1) {
            return null;
        }

        try {
            return BigDecimal::of($price)->multipliedBy(BigDecimal::of(10)->power(max(0, $decimals)))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException) {
            return null;
        }
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
