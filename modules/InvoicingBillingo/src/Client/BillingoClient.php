<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class BillingoClient
{
    /** @param array<string, int|string> $query */
    public function get(string $apiKey, string $path, array $query = []): Response
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-API-KEY' => $apiKey])
                ->withOptions(['allow_redirects' => false])
                ->timeout((int) config('invoicing-billingo.timeout', 15))
                ->get($this->baseUrl().'/'.ltrim($path, '/'), $query);
        } catch (ConnectionException) {
            throw new BillingoApiException(null);
        }

        if (! $response->successful() && $response->status() !== 202) {
            throw new BillingoApiException($response->status());
        }

        return $response;
    }

    /** @param array<string, mixed> $payload */
    public function post(string $apiKey, string $path, array $payload): Response
    {
        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['X-API-KEY' => $apiKey])
                ->withOptions(['allow_redirects' => false])
                ->timeout((int) config('invoicing-billingo.timeout', 15))
                ->post($this->baseUrl().'/'.ltrim($path, '/'), $payload);
        } catch (ConnectionException) {
            throw new BillingoApiException(null);
        }

        if (! $response->successful()) {
            throw new BillingoApiException($response->status(), $this->reasonOf($response));
        }

        return $response;
    }

    private function reasonOf(Response $response): ?string
    {
        if ($response->status() !== 400) {
            return null;
        }

        $message = $response->json('error.message');

        if (! is_string($message)) {
            return null;
        }

        return match (true) {
            str_starts_with($message, 'Duplicate vendor id') => BillingoApiException::DUPLICATE_VENDOR_ID,
            str_starts_with($message, 'Cannot cancel the document') => BillingoApiException::CANNOT_CANCEL_DOCUMENT,
            default => null,
        };
    }

    private function baseUrl(): string
    {
        $baseUrl = rtrim((string) config('invoicing-billingo.base_url'), '/');

        if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new BillingoApiException(null);
        }

        return $baseUrl;
    }
}
