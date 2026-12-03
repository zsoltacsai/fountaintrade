<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;

final readonly class BillingoConfigurationCatalog
{
    public function __construct(private BillingoClient $client) {}

    /**
     * @return array{
     *     document_blocks: list<array{id: int, name: string, prefix: string}>,
     *     bank_accounts: list<array{id: int, name: string, currency: string, account_hint: string}>
     * }
     */
    public function options(InvoiceProviderCredentials $credentials): array
    {
        if ($credentials->providerCode !== 'billingo') {
            throw new BillingoApiException(null);
        }

        $apiKey = $credentials->secret('api_key');

        if ($apiKey === null || trim($apiKey) === '') {
            throw new BillingoApiException(null);
        }

        $blocks = $this->list($apiKey, 'document-blocks', ['type' => 'invoice', 'per_page' => 100]);
        $accounts = $this->list($apiKey, 'bank-accounts', ['per_page' => 100]);

        return [
            'document_blocks' => array_values(array_filter(array_map(static function (mixed $block): ?array {
                if (! is_array($block) || ! is_int($block['id'] ?? null) || $block['id'] < 1 || ! is_string($block['name'] ?? null)) {
                    return null;
                }

                return [
                    'id' => $block['id'],
                    'name' => mb_substr($block['name'], 0, 120),
                    'prefix' => is_string($block['prefix'] ?? null) ? mb_substr($block['prefix'], 0, 32) : '',
                ];
            }, $blocks))),
            'bank_accounts' => array_values(array_filter(array_map(static function (mixed $account): ?array {
                if (! is_array($account) || ! is_int($account['id'] ?? null) || $account['id'] < 1 || ! is_string($account['name'] ?? null)) {
                    return null;
                }

                $number = is_string($account['account_number'] ?? null) ? preg_replace('/\s+/', '', $account['account_number']) : '';

                return [
                    'id' => $account['id'],
                    'name' => mb_substr($account['name'], 0, 120),
                    'currency' => is_string($account['currency'] ?? null) ? mb_substr($account['currency'], 0, 3) : '',
                    'account_hint' => is_string($number) && $number !== '' ? '•••• '.mb_substr($number, -4) : '',
                ];
            }, $accounts))),
        ];
    }

    /** @param array<string, int|string> $query
     *  @return list<mixed>
     */
    private function list(string $apiKey, string $path, array $query): array
    {
        $data = [];
        $lastPage = 1;

        for ($page = 1; $page <= $lastPage; $page++) {
            $response = $this->client->get($apiKey, $path, [...$query, 'page' => $page]);
            $pageData = $response->json('data');
            $responseLastPage = $response->json('last_page');

            if (! is_array($pageData) || ! array_is_list($pageData) || ($responseLastPage !== null && ! is_int($responseLastPage))) {
                throw new BillingoApiException(null);
            }

            $lastPage = max($lastPage, $responseLastPage ?? 1);

            if ($lastPage > 20) {
                throw new BillingoApiException(null);
            }

            array_push($data, ...$pageData);
        }

        return $data;
    }
}
