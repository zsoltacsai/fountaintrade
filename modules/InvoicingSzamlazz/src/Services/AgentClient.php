<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class AgentClient
{
    public function checkConnection(): bool
    {
        try {
            return Http::withOptions(['allow_redirects' => false])
                ->timeout((int) config('invoicing-szamlazz.timeout', 20))
                ->get((string) config('invoicing-szamlazz.endpoint'))
                ->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function send(string $field, string $xml): Response
    {
        try {
            return Http::withOptions(['allow_redirects' => false])
                ->timeout((int) config('invoicing-szamlazz.timeout', 20))
                ->attach($field, $xml, 'request.xml')
                ->post((string) config('invoicing-szamlazz.endpoint'));
        } catch (ConnectionException) {
            throw new RuntimeException('Számlázz.hu response is uncertain; reconcile before another issue attempt.');
        }
    }

    public function assertSuccessful(Response $response): void
    {
        if (! $response->successful()) {
            throw new RuntimeException('Számlázz.hu request failed with HTTP '.$response->status().'.');
        }

        if (str_contains($response->body(), '[ERR]')) {
            preg_match('/\[CEG:(\d+)\]/', $response->body(), $matches);
            throw new RuntimeException('Számlázz.hu request failed with provider code '.($matches[1] ?? 'unknown').'.');
        }
    }
}
