<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use RuntimeException;

final readonly class BillingoSellerProfileVerifier
{
    public function __construct(
        private BillingoClient $client,
        private BillingoConfigurationCatalog $catalog,
        private TenantContext $tenantContext,
    ) {}

    public function verify(
        InvoiceSellerSnapshot $seller,
        InvoiceProviderCredentials $credentials,
        string $blockId,
        string $bankAccountId,
    ): string {
        $apiKey = $credentials->secret('api_key');

        if ($credentials->providerCode !== 'billingo' || $apiKey === null || trim($apiKey) === '') {
            throw new BillingoApiException(null);
        }

        $options = $this->catalog->options($credentials);
        $blockExists = collect($options['document_blocks'])->contains(static fn (array $block): bool => (string) $block['id'] === $blockId);
        $accountExists = collect($options['bank_accounts'])->contains(static fn (array $account): bool => (string) $account['id'] === $bankAccountId);

        if (! $blockExists || ! $accountExists) {
            throw new RuntimeException('Selected Billingo invoice block or bank account is unavailable.');
        }

        $profile = $this->payload($this->client->get($apiKey, 'organization-settings/profile')->json());
        $this->assertProfileMatches($seller, $profile);

        $account = $this->payload($this->client->get($apiKey, 'bank-accounts/'.rawurlencode($bankAccountId))->json());
        $this->assertBankAccountMatches($seller, $account);

        return $this->fingerprint($seller, $credentials, $blockId, $bankAccountId);
    }

    public function matches(
        InvoiceSellerSnapshot $seller,
        InvoiceProviderCredentials $credentials,
        string $blockId,
        string $bankAccountId,
        ?string $storedFingerprint,
    ): bool {
        if (
            $credentials->providerCode !== 'billingo'
            || $storedFingerprint === null
            || preg_match('/^[a-f0-9]{64}$/D', $storedFingerprint) !== 1
        ) {
            return false;
        }

        return hash_equals($storedFingerprint, $this->fingerprint($seller, $credentials, $blockId, $bankAccountId));
    }

    /** @param array<string, mixed> $profile */
    private function assertProfileMatches(InvoiceSellerSnapshot $seller, array $profile): void
    {
        $expected = [
            'name' => $seller->legalName,
            'tax_code' => $seller->taxNumber,
        ];

        foreach ($expected as $field => $value) {
            if (
                ! is_string($value)
                || trim($value) === ''
                || ! is_string($profile[$field] ?? null)
                || $this->normalize($profile[$field]) !== $this->normalize($value)
            ) {
                throw new RuntimeException('Billingo seller profile does not match the tenant invoice profile.');
            }
        }

        foreach ([
            'group_member_tax_number' => $seller->groupTaxNumber,
            'eu_tax_number' => $seller->euVatNumber,
        ] as $field => $expectedValue) {
            $actualValue = $profile[$field] ?? null;

            if ($expectedValue === null || trim($expectedValue) === '') {
                if ($actualValue !== null && (! is_string($actualValue) || trim($actualValue) !== '')) {
                    throw new RuntimeException('Billingo seller tax profile does not match the tenant invoice profile.');
                }

                continue;
            }

            if (! is_string($actualValue) || $this->normalize($actualValue) !== $this->normalize($expectedValue)) {
                throw new RuntimeException('Billingo seller tax profile does not match the tenant invoice profile.');
            }
        }

        $address = $profile['address'] ?? null;

        if (! is_array($address)) {
            throw new RuntimeException('Billingo seller profile address is invalid.');
        }

        foreach ([
            'country_code' => $seller->countryCode,
            'post_code' => $seller->postalCode,
            'city' => $seller->city,
            'address' => $this->sellerAddress($seller),
        ] as $field => $value) {
            if (
                trim($value) === ''
                || ! is_string($address[$field] ?? null)
                || $this->normalize($address[$field]) !== $this->normalize($value)
            ) {
                throw new RuntimeException('Billingo seller address does not match the tenant invoice profile.');
            }
        }
    }

    /** @param array<string, mixed> $account */
    private function assertBankAccountMatches(InvoiceSellerSnapshot $seller, array $account): void
    {
        $providerNumber = $account['account_number'] ?? null;
        $sellerNumbers = array_filter([$seller->bankAccount, $seller->iban], static fn (?string $value): bool => $value !== null && trim($value) !== '');

        if (! is_string($providerNumber) || $sellerNumbers === []) {
            throw new RuntimeException('Billingo bank account cannot be matched to the tenant invoice profile.');
        }

        $providerNumber = $this->normalizeAccount($providerNumber);

        foreach ($sellerNumbers as $sellerNumber) {
            if ($providerNumber === $this->normalizeAccount($sellerNumber)) {
                return;
            }
        }

        throw new RuntimeException('Billingo bank account does not match the tenant invoice profile.');
    }

    private function fingerprint(
        InvoiceSellerSnapshot $seller,
        InvoiceProviderCredentials $credentials,
        string $blockId,
        string $bankAccountId,
    ): string {
        $applicationKey = config('app.key');
        $apiKey = $credentials->secret('api_key');

        if (! is_string($applicationKey) || $applicationKey === '' || $apiKey === null || $apiKey === '') {
            throw new RuntimeException('Billingo verification fingerprint cannot be created.');
        }

        $key = str_starts_with($applicationKey, 'base64:')
            ? base64_decode(substr($applicationKey, 7), true)
            : $applicationKey;

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Billingo verification fingerprint cannot be created.');
        }

        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw new RuntimeException('Tenant context is required for Billingo verification.');
        }

        $snapshot = array_map(fn (mixed $value): mixed => is_string($value) ? $this->normalize($value) : $value, (array) $seller);
        $payload = json_encode([
            'tenant_id' => $tenantId,
            'seller' => $snapshot,
            'provider_key' => hash_hmac('sha256', $apiKey, $key),
            'invoice_block_id' => $blockId,
            'bank_account_id' => $bankAccountId,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $payload, $key);
    }

    private function sellerAddress(InvoiceSellerSnapshot $seller): string
    {
        return implode(' ', array_filter([
            $seller->streetName,
            $seller->streetType,
            $seller->houseNumber,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));
    }

    /** @return array<string, mixed> */
    private function payload(mixed $payload): array
    {
        if (! is_array($payload)) {
            throw new BillingoApiException(null);
        }

        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload = $payload['data'];
        }

        return $payload;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? '');

        return preg_replace('/[\p{P}\p{Z}\s]+/u', '', $value) ?? '';
    }

    private function normalizeAccount(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
    }
}
