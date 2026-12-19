<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Http;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\RefreshesCredentials;
use FountainTrade\ChannelsAllegro\TransportFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;
use Throwable;

final readonly class AllegroClient
{
    private const int MAX_BODY_BYTES = 8_388_608;

    private const int MAX_RETRY_AFTER_SECONDS = 86_400;

    public function __construct(private Factory $http) {}

    /**
     * @param  array<string, scalar>  $query
     *
     * @throws ConnectorFailure
     */
    public function get(ConnectionAccess $access, string $path, array $query = []): AllegroResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->get($path, $query), []);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<int>  $tolerated
     *
     * @throws ConnectorFailure
     */
    public function put(ConnectionAccess $access, string $path, array $body, array $tolerated = []): AllegroResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->withBody((string) json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), AllegroEnvironment::ACCEPT)->put($path), $tolerated);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectorFailure
     */
    public function post(ConnectionAccess $access, string $path, array $body): AllegroResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->withBody((string) json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), AllegroEnvironment::ACCEPT)->post($path), []);
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectorFailure
     */
    public function patch(ConnectionAccess $access, string $path, array $body): AllegroResponse
    {
        return $this->send($access, static fn (PendingRequest $request): Response => $request->withBody((string) json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), AllegroEnvironment::ACCEPT)->patch($path), []);
    }

    /**
     * @throws ConnectorFailure
     */
    public function refreshToken(#[SensitiveParameter] string $refreshToken): AllegroResponse
    {
        $environment = AllegroEnvironment::fromConfig();

        if ($environment->clientId === null || $environment->clientSecret === null || $environment->userAgent === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        try {
            $response = $this->http
                ->withOptions(['allow_redirects' => false, 'verify' => true, 'connect_timeout' => RefreshesCredentials::CONNECT_TIMEOUT_SECONDS, 'timeout' => RefreshesCredentials::TIMEOUT_SECONDS])
                ->withBasicAuth($environment->clientId, $environment->clientSecret)
                ->withUserAgent($environment->userAgent)
                ->acceptJson()
                ->asForm()
                ->post('https://'.$environment->authHost.'/auth/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response, [400]);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @param  list<int>  $tolerated
     *
     * @throws ConnectorFailure
     */
    private function send(ConnectionAccess $access, callable $call, array $tolerated): AllegroResponse
    {
        $environment = AllegroEnvironment::fromConfig();

        if ($access->host() !== $environment->apiHost) {
            throw ConnectorFailure::of(ConnectorFailureReason::BlockedAddress);
        }

        if ($environment->userAgent === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        try {
            $response = $call(
                $access->http($this->http)
                    ->withToken($access->credential('access_token'))
                    ->withUserAgent($environment->userAgent)
                    ->withHeaders(['Accept' => AllegroEnvironment::ACCEPT])
                    ->contentType(AllegroEnvironment::ACCEPT)
            );
        } catch (ConnectionException $exception) {
            throw ConnectorFailure::of(TransportFailure::reasonOf($exception));
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unavailable);
        }

        return $this->read($response, $tolerated);
    }

    /**
     * @param  list<int>  $tolerated
     *
     * @throws ConnectorFailure
     */
    private function read(Response $response, array $tolerated): AllegroResponse
    {
        $status = $response->status();

        if (in_array($status, $tolerated, true)) {
            return new AllegroResponse($status, $this->decode($response, false));
        }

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

        return new AllegroResponse($status, $this->decode($response, true));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(Response $response, bool $required): array
    {
        $raw = $response->body();

        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $decoded = json_decode($raw, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        if ($required) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return [];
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
