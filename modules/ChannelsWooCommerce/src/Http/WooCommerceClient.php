<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Http;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\ChannelsWooCommerce\TransportFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Throwable;

final readonly class WooCommerceClient
{
    public const string API_BASE = '/wp-json/wc/v3/';

    private const int MAX_BODY_BYTES = 8_388_608;

    private const int MAX_RETRY_AFTER_SECONDS = 86_400;

    public function __construct(private Factory $http) {}

    /**
     * @param  array<string, scalar>  $query
     *
     * @throws ConnectorFailure
     */
    public function get(ConnectionAccess $access, string $path, array $query = []): WooCommerceResponse
    {
        $key = $access->credential('consumer_key');
        $secret = $access->credential('consumer_secret');

        try {
            $response = $access->http($this->http)
                ->withBasicAuth($key, $secret)
                ->acceptJson()
                ->get(self::API_BASE.ltrim($path, '/'), $query);
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectorFailure
     */
    public function post(ConnectionAccess $access, string $path, array $body): WooCommerceResponse
    {
        $key = $access->credential('consumer_key');
        $secret = $access->credential('consumer_secret');

        try {
            $response = $access->http($this->http)
                ->withBasicAuth($key, $secret)
                ->acceptJson()
                ->asJson()
                ->post(self::API_BASE.ltrim($path, '/'), $body);
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response);
    }

    /**
     * @param  array<string, scalar>  $query
     *
     * @throws ConnectorFailure
     */
    public function delete(ConnectionAccess $access, string $path, array $query = []): WooCommerceResponse
    {
        $key = $access->credential('consumer_key');
        $secret = $access->credential('consumer_secret');

        try {
            $response = $access->http($this->http)
                ->withBasicAuth($key, $secret)
                ->acceptJson()
                ->delete(self::API_BASE.ltrim($path, '/').($query === [] ? '' : '?'.http_build_query($query)));
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response);
    }

    private function read(Response $response): WooCommerceResponse
    {
        $status = $response->status();

        $reason = match (true) {
            $status === 401 => ConnectorFailureReason::Unauthorized,
            $status === 403 => ConnectorFailureReason::Forbidden,
            $status === 404 => ConnectorFailureReason::NotFound,
            $status === 429 => ConnectorFailureReason::RateLimited,
            $status >= 500 => ConnectorFailureReason::Unavailable,
            $status < 200 || $status >= 300 => ConnectorFailureReason::InvalidResponse,
            default => null,
        };

        if ($reason !== null) {
            throw ConnectorFailure::of($reason, $reason === ConnectorFailureReason::RateLimited ? $this->retryAfter($response) : null);
        }

        $raw = $response->body();

        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $pages = $response->header('X-WP-TotalPages');

        return new WooCommerceResponse($decoded, ctype_digit($pages) ? (int) $pages : null);
    }

    private function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After'));

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return min((int) $value, self::MAX_RETRY_AFTER_SECONDS);
    }
}
