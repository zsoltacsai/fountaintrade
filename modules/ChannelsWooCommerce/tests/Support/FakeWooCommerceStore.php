<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Tests\Support;

use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\RemoteProduct;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;

final class FakeWooCommerceStore
{
    /**
     * @var list<string>
     */
    public array $requests = [];

    /**
     * @param  list<RemoteProduct>  $products
     */
    public function __construct(
        public array $products = [],
        public ?ConnectorFailureReason $failure = null,
        public ?int $failureRetryAfter = null,
        public string $version = '11.3.2',
        public string $decimals = '0',
    ) {}

    public function factory(): Factory
    {
        $factory = new Factory;
        $factory->fake(fn (Request $request) => $this->answer($request));

        return $factory;
    }

    private function answer(Request $request): PromiseInterface
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->requests[] = $path;

        if ($this->failure !== null && $this->failure !== ConnectorFailureReason::UnsupportedVersion) {
            return $this->failing($this->failure);
        }

        $route = substr($path, strlen('/wp-json/wc/v3/'));

        return match (true) {
            $route === 'system_status' => $this->json(['environment' => ['version' => $this->failure === ConnectorFailureReason::UnsupportedVersion ? '2.9.0' : $this->version, 'home_url' => 'https://shop.example']]),
            $route === 'settings/general/woocommerce_currency' => $this->json(['id' => 'woocommerce_currency', 'value' => 'HUF']),
            $route === 'settings/tax/woocommerce_prices_include_tax' => $this->json(['id' => 'woocommerce_prices_include_tax', 'value' => 'yes']),
            $route === 'settings/general/woocommerce_price_num_decimals' => $this->json(['id' => 'woocommerce_price_num_decimals', 'value' => $this->decimals]),
            $route === 'products' => $this->products($request),
            default => Factory::response(['code' => 'rest_no_route'], 404),
        };
    }

    private function products(Request $request): PromiseInterface
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $perPage = max(1, (int) ($query['per_page'] ?? 10));
        $page = max(1, (int) ($query['page'] ?? 1));
        $slice = array_slice($this->products, ($page - 1) * $perPage, $perPage);

        return Factory::response(
            array_map(static fn (RemoteProduct $product): array => [
                'id' => (int) $product->externalId,
                'type' => 'simple',
                'name' => $product->name,
                'sku' => $product->sku ?? '',
                'manage_stock' => $product->stockManaged,
                'stock_quantity' => $product->stockQuantity === null ? null : (int) $product->stockQuantity,
                'regular_price' => $product->priceMinor === null ? '' : (string) $product->priceMinor,
            ], $slice),
            200,
            ['X-WP-Total' => (string) count($this->products), 'X-WP-TotalPages' => (string) max(1, (int) ceil(count($this->products) / $perPage))],
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function json(array $body): PromiseInterface
    {
        return Factory::response($body, 200);
    }

    private function failing(ConnectorFailureReason $reason): PromiseInterface
    {
        return match ($reason) {
            ConnectorFailureReason::Unauthorized => Factory::response(['code' => 'woocommerce_rest_authentication_error'], 401),
            ConnectorFailureReason::Forbidden => Factory::response(['code' => 'forbidden'], 403),
            ConnectorFailureReason::NotFound => Factory::response(['code' => 'rest_no_route'], 404),
            ConnectorFailureReason::RateLimited => Factory::response('', 429, ['Retry-After' => (string) ($this->failureRetryAfter ?? 60)]),
            ConnectorFailureReason::Unavailable => Factory::response('upstream error', 503),
            ConnectorFailureReason::InvalidResponse => Factory::response('<html>not json</html>', 200),
            ConnectorFailureReason::Timeout => throw new ConnectException('cURL error 28: Operation timed out after 15001 milliseconds', new PsrRequest('GET', 'https://shop.example')),
            ConnectorFailureReason::TlsError => throw new ConnectException('cURL error 60: SSL certificate problem: self-signed certificate', new PsrRequest('GET', 'https://shop.example')),
            default => Factory::response('', 500),
        };
    }
}
