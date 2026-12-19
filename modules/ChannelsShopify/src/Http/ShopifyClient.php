<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify\Http;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\ChannelsShopify\TransportFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Throwable;

final readonly class ShopifyClient
{
    public const string HOST_PATTERN = '/^[a-z0-9][a-z0-9-]{0,60}\.myshopify\.com$/';

    private const int MAX_BODY_BYTES = 8_388_608;

    private const int MAX_RETRY_AFTER_SECONDS = 86_400;

    private const int THROTTLE_RETRY_SECONDS = 2;

    public function __construct(private Factory $http) {}

    public static function apiVersion(): string
    {
        $version = config('channels-shopify.api_version');

        return is_string($version) && preg_match('/^\d{4}-(01|04|07|10)$|^unstable$/', $version) === 1 ? $version : '2025-10';
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     *
     * @throws ConnectorFailure
     */
    public function execute(ConnectionAccess $access, string $query, array $variables = []): array
    {
        if (preg_match(self::HOST_PATTERN, $access->host()) !== 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::BlockedAddress);
        }

        $token = $access->credential('access_token');

        try {
            $response = $access->http($this->http)
                ->withHeaders(['X-Shopify-Access-Token' => $token])
                ->acceptJson()
                ->withBody((string) json_encode(['query' => $query, 'variables' => (object) $variables], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'application/json')
                ->post('/admin/api/'.self::apiVersion().'/graphql.json');
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectorFailure
     */
    private function read(Response $response): array
    {
        $status = $response->status();

        $reason = match (true) {
            $status === 401 => ConnectorFailureReason::Unauthorized,
            $status === 402, $status === 403 => ConnectorFailureReason::Forbidden,
            $status === 404 => ConnectorFailureReason::NotFound,
            $status === 423 => ConnectorFailureReason::Unavailable,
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

        $errors = $decoded['errors'] ?? null;

        if (is_array($errors) && $errors !== []) {
            throw $this->failureOf($errors);
        }

        $data = $decoded['data'] ?? null;

        if (! is_array($data)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return $data;
    }

    /**
     * @param  array<mixed>  $errors
     */
    private function failureOf(array $errors): ConnectorFailure
    {
        $codes = [];

        foreach ($errors as $error) {
            $code = is_array($error) && is_array($error['extensions'] ?? null) ? ($error['extensions']['code'] ?? null) : null;

            if (is_string($code)) {
                $codes[] = $code;
            }
        }

        return match (true) {
            in_array('THROTTLED', $codes, true) => ConnectorFailure::of(ConnectorFailureReason::RateLimited, self::THROTTLE_RETRY_SECONDS),
            in_array('ACCESS_DENIED', $codes, true) => ConnectorFailure::of(ConnectorFailureReason::Forbidden),
            in_array('SHOP_INACTIVE', $codes, true), in_array('INTERNAL_SERVER_ERROR', $codes, true) => ConnectorFailure::of(ConnectorFailureReason::Unavailable),
            default => ConnectorFailure::of(ConnectorFailureReason::InvalidResponse),
        };
    }

    private function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After'));

        if ($value === '' || preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return min((int) ceil((float) $value), self::MAX_RETRY_AFTER_SECONDS);
    }
}
