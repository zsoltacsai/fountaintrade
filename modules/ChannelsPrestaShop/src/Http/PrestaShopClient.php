<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop\Http;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\ChannelsPrestaShop\TransportFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

final readonly class PrestaShopClient
{
    private const int MAX_BODY_BYTES = 8_388_608;

    private const int MAX_RETRY_AFTER_SECONDS = 86_400;

    public function __construct(private Factory $http) {}

    /**
     * @param  array<string, scalar>  $query
     *
     * @throws ConnectorFailure
     */
    public function json(ConnectionAccess $access, string $path, array $query = []): PrestaShopResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->acceptJson()->get('/api/'.ltrim($path, '/'), [...$query, 'output_format' => 'JSON']), false);
    }

    /**
     * @param  array<string, scalar>  $query
     *
     * @throws ConnectorFailure
     */
    public function xml(ConnectionAccess $access, string $path, array $query = []): PrestaShopResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->accept('application/xml')->get('/api/'.ltrim($path, '/'), $query), false);
    }

    /**
     * @throws ConnectorFailure
     */
    public function write(ConnectionAccess $access, string $method, string $path, string $xml): PrestaShopResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request
            ->accept('application/xml')
            ->withBody($xml, 'application/xml')
            ->send($method, '/api/'.ltrim($path, '/')), true);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws ConnectorFailure
     */
    private function send(ConnectionAccess $access, callable $call, bool $tolerateRejection): PrestaShopResponse
    {
        $key = $access->credential('api_key');

        try {
            $response = $call($access->http($this->http)->withBasicAuth($key, ''));
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response, $tolerateRejection);
    }

    /**
     * @throws ConnectorFailure
     */
    private function read(Response $response, bool $tolerateRejection): PrestaShopResponse
    {
        $status = $response->status();

        $reason = match (true) {
            $status === 401 => ConnectorFailureReason::Unauthorized,
            $status === 403, $status === 405 => ConnectorFailureReason::Forbidden,
            $status === 404 => ConnectorFailureReason::NotFound,
            $status === 429 => ConnectorFailureReason::RateLimited,
            $status >= 500 => ConnectorFailureReason::Unavailable,
            $tolerateRejection && $status >= 400 && $status < 500 => null,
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

        $version = trim($response->header('PSWS-Version'));
        $decoded = json_decode($raw, true);

        return new PrestaShopResponse(
            $status,
            is_array($decoded) ? $decoded : [],
            $raw,
            $version === '' ? null : $version,
            $status >= 400 ? $this->errorCode($raw) : null,
        );
    }

    private function errorCode(string $raw): string
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, options: LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $code = $xml === false ? '' : trim((string) ($xml->errors->error->code ?? ''));

        return preg_match('/^\d{1,5}$/', $code) === 1 ? 'ps_error_'.$code : 'ps_error';
    }

    private function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After'));

        return $value !== '' && ctype_digit($value) ? min((int) $value, self::MAX_RETRY_AFTER_SECONDS) : null;
    }
}
