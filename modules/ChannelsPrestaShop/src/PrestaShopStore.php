<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\ChannelsPrestaShop\Http\PrestaShopClient;

final readonly class PrestaShopStore
{
    public const string CATEGORY_CREDENTIAL = 'category_id';

    public function __construct(private PrestaShopClient $client) {}

    /**
     * @return array{name: string|null, currencyId: string, languageId: string, homeCategory: string|null, version: string|null}
     *
     * @throws ConnectorFailure
     */
    public function settings(ConnectionAccess $access): array
    {
        $response = $this->client->json($access, 'configurations', [
            'filter[name]' => '[PS_SHOP_NAME|PS_CURRENCY_DEFAULT|PS_LANG_DEFAULT|PS_HOME_CATEGORY]',
            'display' => '[name,value]',
        ]);

        $values = [];

        foreach (is_array($response->json['configurations'] ?? null) ? $response->json['configurations'] : [] as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && is_scalar($row['value'] ?? null)) {
                $values[$row['name']] = (string) $row['value'];
            }
        }

        $currency = $values['PS_CURRENCY_DEFAULT'] ?? '';
        $language = $values['PS_LANG_DEFAULT'] ?? '';

        if (preg_match('/^\d{1,10}$/', $currency) !== 1 || preg_match('/^\d{1,10}$/', $language) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $home = $values['PS_HOME_CATEGORY'] ?? '';

        return [
            'name' => ($values['PS_SHOP_NAME'] ?? '') === '' ? null : $values['PS_SHOP_NAME'],
            'currencyId' => $currency,
            'languageId' => $language,
            'homeCategory' => preg_match('/^\d{1,10}$/', $home) === 1 ? $home : null,
            'version' => $response->version,
        ];
    }

    /**
     * @throws ConnectorFailure
     */
    public function currencyCode(ConnectionAccess $access, string $currencyId): string
    {
        $currency = $this->client->json($access, 'currencies/'.$currencyId)->json['currency'] ?? null;
        $code = is_array($currency) ? ($currency['iso_code'] ?? null) : null;

        if (! is_string($code) || preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return $code;
    }

    public static function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{1,10}$/', $value) === 1;
    }

    /**
     * @param  list<string>  $productIds
     * @return array<string, string>
     */
    public function stockRowIds(ConnectionAccess $access, array $productIds): array
    {
        $rows = $this->client->json($access, 'stock_availables', [
            'display' => '[id,id_product]',
            'filter[id_product]' => '['.implode('|', $productIds).']',
            'filter[id_product_attribute]' => '[0]',
        ])->json['stock_availables'] ?? [];

        $ids = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $product = is_array($row) ? ($row['id_product'] ?? null) : null;
            $id = is_int($id) ? (string) $id : $id;
            $product = is_int($product) ? (string) $product : $product;

            if (PrestaShopStore::isId($id) && PrestaShopStore::isId($product)) {
                $ids[(string) $product] = (string) $id;
            }
        }

        return $ids;
    }

    public function writeQuantity(ConnectionAccess $access, string $productId, string $stockId, int $quantity): PushItemResult
    {
        return $this->change($access, 'stock_availables/'.$stockId, 'stock_available', $productId, static function (\SimpleXMLElement $resource) use ($quantity): void {
            PrestaShopXml::set($resource, 'quantity', (string) $quantity);
        }, false);
    }

    public function writePrice(ConnectionAccess $access, string $productId, string $amount): PushItemResult
    {
        return $this->change($access, 'products/'.$productId, 'product', $productId, static function (\SimpleXMLElement $resource) use ($amount): void {
            PrestaShopXml::set($resource, 'price', $amount);
        }, true);
    }

    /**
     * @param  callable(\SimpleXMLElement): void  $modify
     */
    private function change(ConnectionAccess $access, string $path, string $resourceName, string $key, callable $modify, bool $stripReadOnly): PushItemResult
    {
        $current = $this->client->xml($access, $path);
        $document = PrestaShopXml::parse($current->body);
        $resource = $document === null ? null : PrestaShopXml::resource($document, $resourceName);

        if ($document === null || $resource === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        if ($stripReadOnly) {
            PrestaShopXml::stripReadOnly($resource);
        }

        $modify($resource);
        $response = $this->client->write($access, 'PUT', $path, PrestaShopXml::render($document));

        return $response->status >= 400 ? PushItemResult::rejected($key, $response->errorCode ?? 'ps_error') : PushItemResult::ok($key);
    }
}
