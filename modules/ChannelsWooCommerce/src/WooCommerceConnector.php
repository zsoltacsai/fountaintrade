<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\StoreProfile;
use FountainTrade\ChannelsWooCommerce\Http\WooCommerceClient;
use SensitiveParameter;

final readonly class WooCommerceConnector implements ChannelConnector
{
    public const string KEY = 'woocommerce';

    public const string MINIMUM_VERSION = '3.5';

    private const int BATCH_SIZE = 100;

    private const int MAX_VARIATION_PAGES = 20;

    public function __construct(private WooCommerceClient $client) {}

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
        [$page, $decimals] = $this->readCursor($cursor);

        if ($decimals === null) {
            $decimals = $this->priceDecimals($access);
        }

        $perPage = max(1, min($limit, self::BATCH_SIZE));
        $response = $this->client->get($access, 'products', ['per_page' => $perPage, 'page' => $page, 'orderby' => 'id', 'order' => 'asc']);
        $items = [];

        foreach ($response->body as $row) {
            if (! is_array($row) || ! isset($row['id'])) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $parent = $this->product($row, null, $decimals);
            $items[] = $parent;

            if (($row['type'] ?? null) === 'variable') {
                foreach ($this->variations($access, $parent->externalId, $decimals) as $variation) {
                    $items[] = $variation;
                }
            }
        }

        $hasMore = $response->totalPages !== null ? $page < $response->totalPages : count($response->body) === $perPage;

        return new RemoteProductPage($items, $hasMore ? ($page + 1).':'.$decimals : null);
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        throw $this->notAvailable();
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        throw $this->notAvailable();
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        throw $this->notAvailable();
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array
    {
        throw $this->notAvailable();
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void
    {
        throw $this->notAvailable();
    }

    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice
    {
        throw $this->notAvailable();
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        throw $this->notAvailable();
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        throw $this->notAvailable();
    }

    private function notAvailable(): InvalidChannelOperation
    {
        return InvalidChannelOperation::because('operation_not_available');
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
     * @return array{0: int, 1: ?int}
     */
    private function readCursor(?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            return [1, null];
        }

        if (preg_match('/^(\d{1,6}):(\d)$/', $cursor, $matches) !== 1 || (int) $matches[1] < 1) {
            throw InvalidChannelOperation::because('invalid_cursor');
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    /**
     * @return list<RemoteProduct>
     */
    private function variations(ConnectionAccess $access, string $parentId, int $decimals): array
    {
        $items = [];

        for ($page = 1; $page <= self::MAX_VARIATION_PAGES; $page++) {
            $response = $this->client->get($access, 'products/'.rawurlencode($parentId).'/variations', ['per_page' => self::BATCH_SIZE, 'page' => $page]);

            foreach ($response->body as $row) {
                if (! is_array($row) || ! isset($row['id'])) {
                    throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
                }

                $items[] = $this->product($row, $parentId, $decimals);
            }

            if ($response->totalPages === null ? count($response->body) < self::BATCH_SIZE : $page >= $response->totalPages) {
                break;
            }
        }

        return $items;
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
