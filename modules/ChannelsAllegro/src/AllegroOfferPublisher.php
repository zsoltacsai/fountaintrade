<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\ChannelsAllegro\Http\AllegroClient;
use FountainTrade\Core\Contracts\Money\Currency;
use Throwable;

final readonly class AllegroOfferPublisher
{
    public const string TEMPLATE_CREDENTIAL = 'offer_template';

    private const int TITLE_LIMIT = 75;

    private const int DESCRIPTION_LIMIT = 40000;

    public function __construct(private AllegroClient $client) {}

    public static function enabled(): bool
    {
        return config('channels-allegro.offer_creation') === true;
    }

    /**
     * @param  list<OutboundProduct>  $items
     */
    public function upsert(ConnectionAccess $access, array $items): PushResult
    {
        $template = $this->template($access);

        return new PushResult(array_map(fn (OutboundProduct $item): PushItemResult => $this->publish($access, $item, $template), $items));
    }

    /**
     * @param  array{category_id: string, shipping_rates_id: string, location: array<string, string>, return_policy_id?: string, implied_warranty_id?: string, warranty_id?: string}|null  $template
     */
    private function publish(ConnectionAccess $access, OutboundProduct $item, ?array $template): PushItemResult
    {
        if (! self::enabled()) {
            return PushItemResult::rejected($item->publishKey, 'product_publish_unsupported');
        }

        if (! $item->draft) {
            return PushItemResult::rejected($item->publishKey, 'live_publish_not_allowed');
        }

        $sku = trim($item->sku);
        $title = trim(mb_substr(trim($item->name), 0, self::TITLE_LIMIT));
        $amount = $item->priceMinor === null || $item->priceMinor < 1 ? null : $this->amount($item->priceMinor, $item->currencyCode);

        if ($sku === '' || mb_strlen($sku) > 100 || $title === '' || $amount === null || ($item->stockQuantity !== null && preg_match('/^\d{1,9}$/', $item->stockQuantity) !== 1)) {
            return PushItemResult::rejected($item->publishKey, 'invalid_product');
        }

        if ($template === null) {
            return PushItemResult::rejected($item->publishKey, 'offer_template_missing');
        }

        $held = $this->offersOf($access, $sku);

        if (count($held) > 1) {
            return PushItemResult::rejected($item->publishKey, 'sku_ambiguous');
        }

        if (count($held) === 1) {
            return $this->update($access, $item, $held[0], $title, $amount);
        }

        $body = $this->createBody($item, $sku, $title, $amount, $template);
        $id = $this->client->post($access, '/sale/product-offers', $body)->body['id'] ?? null;

        if (! is_string($id) || $id === '') {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return PushItemResult::ok($item->publishKey, $id);
    }

    /**
     * @param  array{id: string, status: string|null}  $held
     */
    private function update(ConnectionAccess $access, OutboundProduct $item, array $held, string $title, string $amount): PushItemResult
    {
        if ($held['status'] !== 'INACTIVE') {
            return PushItemResult::rejected($item->publishKey, 'sku_taken');
        }

        $this->client->patch($access, '/sale/product-offers/'.rawurlencode($held['id']), [
            'name' => $title,
            'sellingMode' => ['price' => ['amount' => $amount, 'currency' => strtoupper($item->currencyCode)]],
            'stock' => ['available' => (int) ($item->stockQuantity ?? '0'), 'unit' => 'UNIT'],
            'description' => $this->description($item),
        ]);

        return PushItemResult::ok($item->publishKey, $held['id']);
    }

    /**
     * @return list<array{id: string, status: string|null}>
     */
    private function offersOf(ConnectionAccess $access, string $sku): array
    {
        $body = $this->client->get($access, '/sale/offers', ['external.id' => $sku, 'limit' => 2])->body;
        $offers = $body['offers'] ?? null;

        if (! is_array($offers)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $held = [];

        foreach ($offers as $offer) {
            $id = is_array($offer) ? ($offer['id'] ?? null) : null;

            if (! is_string($id) || $id === '') {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $status = is_array($offer['publication'] ?? null) ? ($offer['publication']['status'] ?? null) : null;
            $held[] = ['id' => $id, 'status' => is_string($status) ? $status : null];
        }

        return $held;
    }

    /**
     * @param  array{category_id: string, shipping_rates_id: string, location: array<string, string>, return_policy_id?: string, implied_warranty_id?: string, warranty_id?: string}  $template
     * @return array<string, mixed>
     */
    private function createBody(OutboundProduct $item, string $sku, string $title, string $amount, array $template): array
    {
        $images = $item->image !== null && $item->image->expiresAt->isFuture() ? [$item->image->url] : [];
        $afterSales = array_filter([
            'returnPolicy' => isset($template['return_policy_id']) ? ['id' => $template['return_policy_id']] : null,
            'impliedWarranty' => isset($template['implied_warranty_id']) ? ['id' => $template['implied_warranty_id']] : null,
            'warranty' => isset($template['warranty_id']) ? ['id' => $template['warranty_id']] : null,
        ]);

        return [
            'external' => ['id' => $sku],
            'name' => $title,
            'category' => ['id' => $template['category_id']],
            'productSet' => [['product' => ['name' => $title, 'category' => ['id' => $template['category_id']], 'images' => $images]]],
            'sellingMode' => ['format' => 'BUY_NOW', 'price' => ['amount' => $amount, 'currency' => strtoupper($item->currencyCode)]],
            'stock' => ['available' => (int) ($item->stockQuantity ?? '0'), 'unit' => 'UNIT'],
            'publication' => ['status' => 'INACTIVE'],
            'description' => $this->description($item),
            'images' => $images,
            'delivery' => ['shippingRates' => ['id' => $template['shipping_rates_id']]],
            'location' => $template['location'],
            'payments' => ['invoice' => 'VAT'],
            ...($afterSales === [] ? [] : ['afterSalesServices' => $afterSales]),
        ];
    }

    /**
     * @return array{sections: list<array{items: list<array{type: string, content: string}>}>}
     */
    private function description(OutboundProduct $item): array
    {
        $text = trim(strip_tags((string) $item->description));
        $content = '<p>'.htmlspecialchars(mb_substr($text === '' ? $item->name : $text, 0, self::DESCRIPTION_LIMIT), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>';

        return ['sections' => [['items' => [['type' => 'TEXT', 'content' => $content]]]]];
    }

    /**
     * @return array{category_id: string, shipping_rates_id: string, location: array<string, string>, return_policy_id?: string, implied_warranty_id?: string, warranty_id?: string}|null
     */
    private function template(ConnectionAccess $access): ?array
    {
        if (! in_array(self::TEMPLATE_CREDENTIAL, $access->credentialNames(), true)) {
            return null;
        }

        $decoded = json_decode($access->credential(self::TEMPLATE_CREDENTIAL), true);

        if (! is_array($decoded)) {
            return null;
        }

        $category = $decoded['category_id'] ?? null;
        $rates = $decoded['shipping_rates_id'] ?? null;
        $location = $decoded['location'] ?? null;

        if (! is_string($category) || preg_match('/^\d{1,12}$/', $category) !== 1 || ! $this->identifier($rates) || ! is_array($location)) {
            return null;
        }

        $country = $location['country_code'] ?? null;
        $city = $location['city'] ?? null;
        $post = $location['post_code'] ?? null;
        $province = $location['province'] ?? null;

        if (! is_string($country) || preg_match('/^[A-Z]{2}$/', $country) !== 1 || ! is_string($city) || $city === '' || ! is_string($post) || $post === '') {
            return null;
        }

        $template = [
            'category_id' => $category,
            'shipping_rates_id' => (string) $rates,
            'location' => [
                'countryCode' => $country,
                'city' => $city,
                'postCode' => $post,
                ...(is_string($province) && $province !== '' ? ['province' => strtoupper($province)] : []),
            ],
        ];

        foreach (['return_policy_id', 'implied_warranty_id', 'warranty_id'] as $key) {
            if (isset($decoded[$key])) {
                if (! $this->identifier($decoded[$key])) {
                    return null;
                }

                $template[$key] = (string) $decoded[$key];
            }
        }

        return $template;
    }

    private function identifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9-]{1,64}$/', $value) === 1;
    }

    private function amount(int $minor, string $currency): ?string
    {
        try {
            $digits = Currency::of($currency)->fractionDigits;

            return (string) BigDecimal::of($minor)->dividedBy(BigDecimal::of(10)->power($digits), $digits, RoundingMode::HalfUp);
        } catch (Throwable) {
            return null;
        }
    }
}
