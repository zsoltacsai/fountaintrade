<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Support;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\AuthorizeLinkConnector;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RefreshesCredentials;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\RemoteWebhook;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Contracts\StoreProfile;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use JsonException;
use SensitiveParameter;

final class FakeConnector implements AuthorizeLinkConnector, ChannelConnector, RefreshesCredentials, RequiresFeature
{
    public const string SIGNATURE_HEADER = 'x-fake-signature';

    /**
     * @var array<string, RemoteProduct>
     */
    private array $products = [];

    /**
     * @var array<string, array{price: ?int, publishKey: ?string}>
     */
    private array $extras = [];

    /**
     * @var array<string, RemoteWebhook>
     */
    private array $webhooks = [];

    /**
     * @var array<string, int>
     */
    private array $calls = [];

    public ?\Closure $onVerify = null;

    public ?\Closure $onPushStock = null;

    public ?string $requiredFlag = null;

    public ?\Closure $onExpiryCheck = null;

    public ?\Closure $onRefresh = null;

    public ?ConnectorFailureReason $failure = null;

    public ?int $failureRetryAfter = null;

    public bool $signedWithTimestampAndNonce = false;

    /**
     * @var list<array{url: string, secret: string}>
     */
    public array $registrations = [];

    /**
     * @var array<int|string, string>
     */
    public array $rejectionCodes = [];

    /**
     * @var list<list<string>>
     */
    public array $pushedBatches = [];

    /**
     * @var list<OutboundProduct>
     */
    public array $upserted = [];

    private int $created = 0;

    private int $webhookSequence = 0;

    private bool $createResponseLost;

    public function __construct(private StoreScenario $scenario = new StoreScenario)
    {
        $this->createResponseLost = $scenario->loseCreateResponse;
        $this->failure = $scenario->failure;
        $this->failureRetryAfter = $scenario->failureRetryAfter;

        foreach ($scenario->products as $product) {
            $this->products[$product->externalId] = $product;
            $this->extras[$product->externalId] = ['price' => $product->priceMinor, 'publishKey' => $product->publishKey];
        }
    }

    public function authorizeUrl(string $baseUrl, #[SensitiveParameter] string $pairingToken, string $callbackUrl, string $returnUrl): string
    {
        return $baseUrl.'/fake-authorize?user_id='.$pairingToken.'&callback_url='.rawurlencode($callbackUrl);
    }

    public function credentialsFromCallback(#[SensitiveParameter] array $payload): ?array
    {
        $key = $payload['api_key'] ?? null;
        $secret = $payload['api_secret'] ?? null;

        return is_string($key) && is_string($secret) && $key !== '' && $secret !== '' ? ['api_key' => $key, 'api_secret' => $secret] : null;
    }

    public function key(): string
    {
        return 'fake';
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(
            batchSize: 100,
            fieldGroups: [FieldGroup::Stock, FieldGroup::Price, FieldGroup::Product],
            supportsWebhooks: true,
            priceBasis: PriceBasis::Gross,
            integerStock: true,
            signatureHasTimestamp: $this->signedWithTimestampAndNonce,
            signatureHasNonce: $this->signedWithTimestampAndNonce,
            storesMetadata: true,
            searchesMetadata: true,
            credentialFields: ['api_key', 'api_secret'],
        );
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        $this->enter('verify');

        if ($this->onVerify !== null) {
            ($this->onVerify)($access);
        }

        return new StoreProfile('Fake store', 'https://'.$access->host(), 'HUF', true, '9.9.9');
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        $this->enter('listProducts');

        $all = $this->storedProducts();
        $offset = (int) $cursor;

        return new RemoteProductPage(array_slice($all, $offset, $limit), $offset + $limit < count($all) ? (string) ($offset + $limit) : null);
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        $this->enter('pushStock');
        $results = [];
        $this->pushedBatches[] = array_map(static fn ($item): string => $item->externalId.'='.$item->quantity, $items);

        if ($this->onPushStock !== null) {
            ($this->onPushStock)($items);
        }

        foreach ($items as $item) {
            $rejection = $this->rejection($item->externalId);

            if ($rejection !== null) {
                $results[] = $rejection;

                continue;
            }

            $product = $this->products[$item->externalId];
            $this->products[$item->externalId] = new RemoteProduct(
                $product->externalId,
                $product->externalParentId,
                $product->sku,
                $product->name,
                $product->stockManaged,
                (string) (int) floor((float) $item->quantity),
                $product->priceMinor,
                $product->barcode,
                $product->publishKey,
            );
            $results[] = PushItemResult::ok($item->externalId);
        }

        return new PushResult($results);
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        $this->enter('pushPrices');
        $results = [];

        foreach ($items as $item) {
            $rejection = $this->rejection($item->externalId);

            if ($rejection !== null) {
                $results[] = $rejection;

                continue;
            }

            $this->extras[$item->externalId]['price'] = $item->amountMinor;
            $results[] = PushItemResult::ok($item->externalId);
        }

        return new PushResult($results);
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        $this->enter('upsertProducts');
        $results = [];

        foreach ($items as $item) {
            $this->upserted[] = $item;
        }

        foreach ($items as $item) {
            $externalId = $item->externalId ?? $this->findByPublishKey($item->publishKey);

            if ($item->externalId === null && $externalId !== null && ($this->products[$externalId]->sku ?? $item->sku) !== $item->sku) {
                $results[] = PushItemResult::rejected($item->publishKey, 'publish_key_conflict');

                continue;
            }

            if ($externalId === null) {
                $holders = $this->holdersOfSku($item->sku, null);

                if ($holders !== []) {
                    $results[] = PushItemResult::rejected($item->publishKey, count($holders) > 1 ? 'sku_ambiguous' : 'sku_taken');

                    continue;
                }

                $externalId = 'p'.(++$this->created);
                $this->products[$externalId] = new RemoteProduct($externalId, null, $item->sku, $item->name, true, $item->stockQuantity, $item->priceMinor);
                $this->extras[$externalId] = ['price' => $item->priceMinor, 'publishKey' => $item->publishKey];
                $this->bump('create');

                if ($this->createResponseLost) {
                    $this->createResponseLost = false;

                    throw ConnectorFailure::of(ConnectorFailureReason::Timeout);
                }
            } elseif (isset($this->products[$externalId])) {
                $existing = $this->products[$externalId];

                if ($existing->sku !== $item->sku && $this->holdersOfSku($item->sku, $externalId) !== []) {
                    $results[] = PushItemResult::rejected($item->publishKey, 'sku_conflict');

                    continue;
                }

                $this->products[$externalId] = new RemoteProduct($externalId, $existing->externalParentId, $item->sku, $item->name, $existing->stockManaged, $item->stockQuantity ?? $existing->stockQuantity);
                $this->extras[$externalId]['price'] = $item->priceMinor;
            } else {
                $results[] = PushItemResult::rejected($item->publishKey, 'remote_missing');

                continue;
            }

            $results[] = PushItemResult::ok($item->publishKey, $externalId);
        }

        return new PushResult($results);
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array
    {
        $this->enter('registerWebhooks');
        $registered = [];
        $this->registrations[] = ['url' => $callbackUrl, 'secret' => $secret];

        foreach (['order.created', 'order.updated', 'order.deleted'] as $topic) {
            $webhook = new RemoteWebhook('w'.(++$this->webhookSequence), $topic, true, $callbackUrl);
            $this->webhooks[$webhook->externalId] = $webhook;
            $registered[] = $webhook;
        }

        return $registered;
    }

    public function listWebhooks(ConnectionAccess $access): array
    {
        $this->enter('listWebhooks');

        return array_values($this->webhooks);
    }

    public function hideWebhookUrl(string $externalId): void
    {
        $hook = $this->webhooks[$externalId];
        $this->webhooks[$externalId] = new RemoteWebhook($hook->externalId, $hook->topic, $hook->active, null);
    }

    public function deactivateWebhook(string $externalId): void
    {
        $hook = $this->webhooks[$externalId];
        $this->webhooks[$externalId] = new RemoteWebhook($hook->externalId, $hook->topic, false, $hook->deliveryUrl);
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void
    {
        $this->enter('removeWebhooks');

        foreach ($externalIds as $externalId) {
            unset($this->webhooks[$externalId]);
        }
    }

    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice
    {
        $this->calls['verifyWebhook'] = ($this->calls['verifyWebhook'] ?? 0) + 1;

        $signature = null;

        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === self::SIGNATURE_HEADER) {
                $signature = $value;
            }
        }

        if ($signature === null || ! $this->signedByAny($rawBody, $signature, $secrets)) {
            return null;
        }

        try {
            $payload = json_decode($rawBody, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        if (! is_array($payload) || ! isset($payload['id'], $payload['topic'], $payload['resource'], $payload['resource_id'])) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return new InboundNotice((string) $payload['id'], (string) $payload['topic'], (string) $payload['resource'], (string) $payload['resource_id'], hash('sha256', $rawBody), isset($payload['signed_at']) ? (int) $payload['signed_at'] : null, isset($payload['nonce']) ? (string) $payload['nonce'] : null);
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        $this->enter('fetchOrder');

        foreach ($this->scenario->orders as $order) {
            if ($order->externalId === $externalId) {
                return $order;
            }
        }

        return null;
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        $this->enter('listOrdersModifiedSince');

        $matching = array_values(array_filter($this->scenario->orders, static fn (RemoteOrder $order): bool => $order->modifiedAt->greaterThanOrEqualTo($since)));
        usort($matching, static fn (RemoteOrder $a, RemoteOrder $b): int => [$a->modifiedAt->getTimestamp(), $a->externalId] <=> [$b->modifiedAt->getTimestamp(), $b->externalId]);
        $offset = (int) $cursor;

        return new RemoteOrderPage(array_slice($matching, $offset, $limit), $offset + $limit < count($matching) ? (string) ($offset + $limit) : null);
    }

    /**
     * @param  list<RemoteOrder>  $orders
     */
    public function useOrders(array $orders): void
    {
        $this->scenario = new StoreScenario($this->scenario->products, $orders);
    }

    /**
     * @param  list<RemoteProduct>  $products
     */
    public function useProducts(array $products): void
    {
        $this->products = [];
        $this->extras = [];

        foreach ($products as $product) {
            $this->products[$product->externalId] = $product;
            $this->extras[$product->externalId] = ['price' => $product->priceMinor, 'publishKey' => $product->publishKey];
        }
    }

    public function calls(string $operation): int
    {
        return $this->calls[$operation] ?? 0;
    }

    public function featureFlag(): ?string
    {
        return $this->requiredFlag;
    }

    public function credentialsExpireAt(ConnectionAccess $access): ?CarbonImmutable
    {
        if ($this->onExpiryCheck !== null) {
            ($this->onExpiryCheck)();
        }

        return in_array('access_expires_at', $access->credentialNames(), true)
            ? CarbonImmutable::createFromTimestamp((int) $access->credential('access_expires_at'))
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function refreshCredentials(ConnectionAccess $access): array
    {
        $this->bump('refreshCredentials');

        if ($this->onRefresh !== null) {
            return ($this->onRefresh)($access);
        }

        $number = $this->calls['refreshCredentials'];

        return [
            'access_token' => 'access-'.$number,
            'refresh_token' => 'refresh-'.$number,
            'access_expires_at' => (string) CarbonImmutable::now()->addHours(12)->getTimestamp(),
        ];
    }

    public function createCalls(): int
    {
        return $this->calls['create'] ?? 0;
    }

    /**
     * @return list<RemoteProduct>
     */
    public function storedProducts(): array
    {
        return array_values(array_map(fn (RemoteProduct $product): RemoteProduct => $this->current($product), $this->products));
    }

    /**
     * @return list<RemoteWebhook>
     */
    public function registeredWebhooks(): array
    {
        return array_values($this->webhooks);
    }

    public static function signature(string $rawBody, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
    }

    private function enter(string $operation): void
    {
        $this->bump($operation);

        if ($this->failure !== null) {
            throw ConnectorFailure::of($this->failure, $this->failureRetryAfter);
        }
    }

    private function bump(string $operation): void
    {
        $this->calls[$operation] = ($this->calls[$operation] ?? 0) + 1;
    }

    private function rejection(string $externalId): ?PushItemResult
    {
        if (isset($this->rejectionCodes[$externalId])) {
            return PushItemResult::rejected($externalId, $this->rejectionCodes[$externalId]);
        }

        if (in_array($externalId, $this->scenario->missingExternalIds, true) || ! isset($this->products[$externalId])) {
            return PushItemResult::rejected($externalId, 'remote_missing');
        }

        if (in_array($externalId, $this->scenario->rejectedExternalIds, true)) {
            return PushItemResult::rejected($externalId, 'rejected_value');
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function holdersOfSku(string $sku, ?string $except): array
    {
        $holders = [];

        foreach ($this->products as $externalId => $product) {
            if ((string) $externalId !== $except && $product->sku === $sku) {
                $holders[] = (string) $externalId;
            }
        }

        return $holders;
    }

    private function findByPublishKey(string $publishKey): ?string
    {
        foreach ($this->extras as $externalId => $extra) {
            if ($extra['publishKey'] === $publishKey) {
                return (string) $externalId;
            }
        }

        return null;
    }

    private function current(RemoteProduct $product): RemoteProduct
    {
        $extra = $this->extras[$product->externalId] ?? ['price' => null, 'publishKey' => null];

        return new RemoteProduct(
            $product->externalId,
            $product->externalParentId,
            $product->sku,
            $product->name,
            $product->stockManaged,
            $product->stockQuantity,
            $extra['price'],
            $product->barcode,
            $extra['publishKey'],
        );
    }

    /**
     * @param  list<string>  $secrets
     */
    private function signedByAny(string $rawBody, string $signature, array $secrets): bool
    {
        $matched = false;

        foreach ($secrets as $secret) {
            $matched = hash_equals(self::signature($rawBody, $secret), $signature) || $matched;
        }

        return $matched;
    }
}
