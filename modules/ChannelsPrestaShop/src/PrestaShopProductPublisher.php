<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\ChannelsPrestaShop\Http\PrestaShopClient;

final readonly class PrestaShopProductPublisher
{
    private const int NAME_LIMIT = 128;

    private const int REFERENCE_LIMIT = 64;

    private const int DESCRIPTION_LIMIT = 40000;

    public function __construct(private PrestaShopClient $client, private PrestaShopStore $store) {}

    public static function livePublishAllowed(): bool
    {
        return config('channels-prestashop.live_publish') === true;
    }

    /**
     * @param  list<OutboundProduct>  $items
     */
    public function upsert(ConnectionAccess $access, array $items): PushResult
    {
        return new PushResult(array_map(fn (OutboundProduct $item): PushItemResult => $this->publish($access, $item), $items));
    }

    private function publish(ConnectionAccess $access, OutboundProduct $item): PushItemResult
    {
        if (! $item->draft && ! self::livePublishAllowed()) {
            return PushItemResult::rejected($item->publishKey, 'live_publish_not_allowed');
        }

        $sku = trim($item->sku);
        $name = trim(mb_substr(trim($item->name), 0, self::NAME_LIMIT));
        $amount = $item->priceMinor === null || $item->priceMinor < 1 ? null : PrestaShopMoney::amount($item->priceMinor, $item->currencyCode);

        if ($sku === '' || mb_strlen($sku) > self::REFERENCE_LIMIT || preg_match('/[\[\]|,%;<>={}#]/', $sku) === 1 || $name === '' || preg_match('/[<>;=#{}]/', $name) === 1 || $amount === null || $item->publishKey === '' || mb_strlen($item->publishKey) > self::REFERENCE_LIMIT || ($item->stockQuantity !== null && preg_match('/^\d{1,9}$/', $item->stockQuantity) !== 1)) {
            return PushItemResult::rejected($item->publishKey, 'invalid_product');
        }

        $rows = $this->client->json($access, 'products', ['filter[reference]' => '['.$sku.']', 'display' => '[id,reference,supplier_reference]'])->json['products'] ?? [];
        $held = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $id = is_int($id) ? (string) $id : $id;

            if (! PrestaShopStore::isId($id) || ! is_array($row)) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            if (($row['reference'] ?? null) === $sku) {
                $key = $row['supplier_reference'] ?? null;
                $held[] = ['id' => (string) $id, 'publishKey' => is_string($key) && $key !== '' ? $key : null];
            }
        }

        if (count($held) > 1) {
            return PushItemResult::rejected($item->publishKey, 'sku_ambiguous');
        }

        if (count($held) === 1) {
            return $held[0]['publishKey'] === $item->publishKey
                ? $this->update($access, $item, $held[0]['id'], $name, $amount)
                : PushItemResult::rejected($item->publishKey, 'sku_taken');
        }

        return $this->create($access, $item, $sku, $name, $amount);
    }

    private function create(ConnectionAccess $access, OutboundProduct $item, string $sku, string $name, string $amount): PushItemResult
    {
        $settings = $this->store->settings($access);
        $category = $this->category($access, $settings['homeCategory']);
        $blank = $this->client->xml($access, 'products', ['schema' => 'blank']);
        $document = PrestaShopXml::parse($blank->body);
        $product = $document === null ? null : PrestaShopXml::resource($document, 'product');

        if ($document === null || $product === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        PrestaShopXml::stripReadOnly($product);
        $this->fill($product, $item, $name, $amount, $settings['languageId']);
        PrestaShopXml::set($product, 'reference', $sku);
        PrestaShopXml::set($product, 'supplier_reference', $item->publishKey);
        PrestaShopXml::set($product, 'active', $item->draft ? '0' : '1');
        PrestaShopXml::set($product, 'state', '1');
        PrestaShopXml::set($product, 'id_category_default', $category);
        PrestaShopXml::set($product, 'minimal_quantity', '1');
        PrestaShopXml::set($product, 'available_for_order', '1');
        PrestaShopXml::set($product, 'show_price', '1');
        PrestaShopXml::setLocalized($product, 'link_rewrite', PrestaShopXml::slug($name), $settings['languageId']);
        $this->associate($product, $category);

        $response = $this->client->write($access, 'POST', 'products', PrestaShopXml::render($document));

        if ($response->status >= 400) {
            return PushItemResult::rejected($item->publishKey, $response->errorCode ?? 'ps_error');
        }

        $created = PrestaShopXml::parse($response->body);
        $id = $created === null ? null : trim((string) ($created->product->id ?? ''));

        if (! PrestaShopStore::isId($id)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $stock = $this->setStock($access, $item, (string) $id);

        return $stock ?? PushItemResult::ok($item->publishKey, (string) $id);
    }

    private function update(ConnectionAccess $access, OutboundProduct $item, string $id, string $name, string $amount): PushItemResult
    {
        $current = $this->client->xml($access, 'products/'.$id);
        $document = PrestaShopXml::parse($current->body);
        $product = $document === null ? null : PrestaShopXml::resource($document, 'product');

        if ($document === null || $product === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        PrestaShopXml::stripReadOnly($product);
        $this->fill($product, $item, $name, $amount, $this->store->settings($access)['languageId']);
        $response = $this->client->write($access, 'PUT', 'products/'.$id, PrestaShopXml::render($document));

        if ($response->status >= 400) {
            return PushItemResult::rejected($item->publishKey, $response->errorCode ?? 'ps_error');
        }

        return $this->setStock($access, $item, $id) ?? PushItemResult::ok($item->publishKey, $id);
    }

    private function fill(\SimpleXMLElement $product, OutboundProduct $item, string $name, string $amount, string $languageId): void
    {
        PrestaShopXml::set($product, 'price', $amount);
        PrestaShopXml::setLocalized($product, 'name', $name, $languageId);
        PrestaShopXml::setLocalized($product, 'description', $this->description($item), $languageId);
    }

    private function setStock(ConnectionAccess $access, OutboundProduct $item, string $id): ?PushItemResult
    {
        if ($item->stockQuantity === null) {
            return null;
        }

        $stockId = $this->store->stockRowIds($access, [$id])[$id] ?? null;

        if ($stockId === null) {
            return PushItemResult::rejected($item->publishKey, 'stock_row_missing');
        }

        $result = $this->store->writeQuantity($access, $id, $stockId, (int) $item->stockQuantity);

        return $result->errorCode === null ? null : PushItemResult::rejected($item->publishKey, $result->errorCode);
    }

    private function category(ConnectionAccess $access, ?string $home): string
    {
        if (in_array(PrestaShopStore::CATEGORY_CREDENTIAL, $access->credentialNames(), true)) {
            $configured = $access->credential(PrestaShopStore::CATEGORY_CREDENTIAL);

            if (PrestaShopStore::isId($configured)) {
                return $configured;
            }
        }

        return $home ?? throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
    }

    private function associate(\SimpleXMLElement $product, string $category): void
    {
        if (! isset($product->associations)) {
            $product->addChild('associations');
        }

        if (isset($product->associations->categories)) {
            unset($product->associations->categories);
        }

        $categories = $product->associations->addChild('categories');
        $categories->addChild('category')->addChild('id', $category);
    }

    private function description(OutboundProduct $item): string
    {
        $text = trim(strip_tags((string) $item->description));

        return '<p>'.htmlspecialchars(mb_substr($text === '' ? $item->name : $text, 0, self::DESCRIPTION_LIMIT), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>';
    }
}
