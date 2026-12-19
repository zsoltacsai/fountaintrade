<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use FountainTrade\Channels\Contracts\RefreshesCredentials;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderPage;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\RemoteProductPage;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Contracts\StoreProfile;
use FountainTrade\ChannelsAllegro\Http\AllegroClient;
use FountainTrade\Core\Contracts\Money\Currency;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

final readonly class AllegroConnector implements ChannelConnector, RefreshesCredentials, RequiresFeature
{
    public const string FLAG = 'channels.allegro';

    public const string KEY = 'allegro';

    private const int BATCH_SIZE = 100;

    private const array MARKETPLACE_CURRENCIES = [
        'allegro-pl' => 'PLN',
        'allegro-cz' => 'CZK',
        'allegro-sk' => 'EUR',
        'allegro-hu' => 'HUF',
    ];

    private const string QUANTITY_COMMAND = 'offer-quantity-change-commands';

    private const string PRICE_COMMAND = 'offer-price-change-commands';

    public function __construct(private AllegroClient $client, private AllegroOrderMapper $orders = new AllegroOrderMapper) {}

    public function featureFlag(): string
    {
        return self::FLAG;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(
            batchSize: self::BATCH_SIZE,
            fieldGroups: [FieldGroup::Stock, FieldGroup::Price],
            supportsWebhooks: false,
            priceBasis: PriceBasis::Gross,
            integerStock: true,
            signatureHasTimestamp: false,
            signatureHasNonce: false,
            providesRevision: true,
            storesMetadata: false,
            searchesMetadata: false,
            credentialFields: ['access_token', 'refresh_token', 'access_expires_at'],
        );
    }

    public function credentialsExpireAt(ConnectionAccess $access): ?CarbonImmutable
    {
        $value = in_array('access_expires_at', $access->credentialNames(), true) ? $access->credential('access_expires_at') : '';

        return CarbonImmutable::createFromTimestamp(ctype_digit($value) ? (int) $value : 0);
    }

    public function refreshCredentials(ConnectionAccess $access): array
    {
        $response = $this->client->refreshToken($access->credential('refresh_token'));

        if ($response->status === 400) {
            throw ConnectorFailure::of(ConnectorFailureReason::Unauthorized);
        }

        $accessToken = $response->body['access_token'] ?? null;
        $refreshToken = $response->body['refresh_token'] ?? null;
        $lifetime = $response->body['expires_in'] ?? null;

        if (! is_string($accessToken) || $accessToken === '' || ! is_string($refreshToken) || $refreshToken === '' || ! is_int($lifetime) || $lifetime < 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'access_expires_at' => (string) CarbonImmutable::now()->addSeconds($lifetime)->getTimestamp(),
        ];
    }

    public function verify(ConnectionAccess $access): StoreProfile
    {
        $me = $this->client->get($access, '/me')->body;
        $login = $me['login'] ?? null;
        $marketplace = is_array($me['baseMarketplace'] ?? null) ? ($me['baseMarketplace']['id'] ?? null) : null;

        if (! is_string($login) || $login === '' || ! is_string($marketplace) || ! isset(self::MARKETPLACE_CURRENCIES[$marketplace])) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        return new StoreProfile(
            name: $login,
            url: 'https://'.$access->host(),
            currencyCode: self::MARKETPLACE_CURRENCIES[$marketplace],
            pricesIncludeTax: true,
            platformVersion: null,
        );
    }

    public function listProducts(ConnectionAccess $access, ?string $cursor, int $limit): RemoteProductPage
    {
        $offset = $cursor !== null && ctype_digit($cursor) ? (int) $cursor : 0;
        $limit = max(1, min($limit, self::BATCH_SIZE));
        $body = $this->client->get($access, '/sale/offers', ['limit' => $limit, 'offset' => $offset, 'publication.status' => 'ACTIVE'])->body;
        $offers = is_array($body['offers'] ?? null) ? array_values($body['offers']) : null;
        $total = $body['totalCount'] ?? null;

        if ($offers === null || ! is_int($total)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $items = [];

        foreach ($offers as $offer) {
            $items[] = $this->product($offer);
        }

        $next = $offset + count($offers);

        return new RemoteProductPage($items, $offers !== [] && $next < $total ? (string) $next : null);
    }

    public function pushStock(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];
        $groups = [];

        foreach ($items as $item) {
            if (! $item instanceof OutboundStock) {
                continue;
            }

            if (preg_match('/^\d+$/', $item->quantity) !== 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_quantity');
            } elseif ((int) $item->quantity === 0) {
                $results[] = PushItemResult::rejected($item->externalId, 'zero_stock_unsupported');
            } else {
                $groups[(int) $item->quantity][] = $item->externalId;
            }
        }

        foreach ($groups as $quantity => $offerIds) {
            $modification = ['changeType' => 'FIXED', 'value' => $quantity];
            array_push($results, ...$this->command($access, self::QUANTITY_COMMAND, $modification, $offerIds));
        }

        return new PushResult($results);
    }

    public function pushPrices(ConnectionAccess $access, array $items): PushResult
    {
        $results = [];
        $groups = [];

        foreach ($items as $item) {
            if (! $item instanceof OutboundPrice) {
                continue;
            }

            if ($item->basis === PriceBasis::Net || $item->amountMinor < 1) {
                $results[] = PushItemResult::rejected($item->externalId, 'invalid_price');

                continue;
            }

            $groups[$item->currencyCode.'|'.$item->amountMinor][] = $item->externalId;
        }

        foreach ($groups as $key => $offerIds) {
            [$currency, $minor] = explode('|', $key);
            $amount = $this->amount((int) $minor, $currency);

            if ($amount === null) {
                foreach ($offerIds as $offerId) {
                    $results[] = PushItemResult::rejected($offerId, 'invalid_price');
                }

                continue;
            }

            $modification = ['type' => 'FIXED_PRICE', 'price' => ['amount' => $amount, 'currency' => strtoupper($currency)]];
            array_push($results, ...$this->command($access, self::PRICE_COMMAND, $modification, $offerIds));
        }

        return new PushResult($results);
    }

    public function upsertProducts(ConnectionAccess $access, array $items): PushResult
    {
        return new PushResult(array_values(array_map(
            static fn (mixed $item): PushItemResult => PushItemResult::rejected($item instanceof OutboundProduct ? $item->publishKey : 'unknown', 'product_publish_unsupported'),
            $items,
        )));
    }

    public function registerWebhooks(ConnectionAccess $access, string $callbackUrl, #[SensitiveParameter] string $secret): array
    {
        return [];
    }

    public function listWebhooks(ConnectionAccess $access): array
    {
        return [];
    }

    public function removeWebhooks(ConnectionAccess $access, array $externalIds): void {}

    public function verifyWebhook(string $rawBody, array $headers, #[SensitiveParameter] array $secrets): ?InboundNotice
    {
        return null;
    }

    public function fetchOrder(ConnectionAccess $access, string $externalId): ?RemoteOrder
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $externalId) !== 1) {
            return null;
        }

        try {
            $body = $this->client->get($access, '/order/checkout-forms/'.$externalId)->body;
        } catch (ConnectorFailure $failure) {
            if ($failure->reason === ConnectorFailureReason::NotFound) {
                return null;
            }

            throw $failure;
        }

        return $this->orders->map($body);
    }

    public function listOrdersModifiedSince(ConnectionAccess $access, CarbonImmutable $since, ?string $cursor, int $limit): RemoteOrderPage
    {
        $offset = $cursor !== null && ctype_digit($cursor) ? (int) $cursor : 0;
        $limit = max(1, min($limit, self::BATCH_SIZE));
        $body = $this->client->get($access, '/order/checkout-forms', [
            'limit' => $limit,
            'offset' => $offset,
            'updatedAt.gte' => $since->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ])->body;
        $forms = is_array($body['checkoutForms'] ?? null) ? array_values($body['checkoutForms']) : null;
        $total = $body['totalCount'] ?? null;

        if ($forms === null || ! is_int($total)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $items = [];

        foreach ($forms as $form) {
            if (! is_array($form)) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $items[] = $this->orders->map($form);
        }

        $next = $offset + count($forms);

        return new RemoteOrderPage($items, $forms !== [] && $next < $total && $next < 10_000 ? (string) $next : null);
    }

    /**
     * @param  array<string, mixed>  $modification
     * @param  list<string>  $offerIds
     * @return list<PushItemResult>
     *
     * @throws ConnectorFailure
     */
    private function command(ConnectionAccess $access, string $kind, array $modification, array $offerIds): array
    {
        $results = [];

        foreach (array_chunk($offerIds, self::BATCH_SIZE) as $chunk) {
            $commandId = (string) Str::uuid();
            $put = $this->client->put($access, '/sale/'.$kind.'/'.$commandId, [
                'modification' => $modification,
                'offerCriteria' => [['type' => 'CONTAINS_OFFERS', 'offers' => array_map(static fn (string $id): array => ['id' => $id], $chunk)]],
            ], [400, 409, 422]);

            if ($put->status !== 201) {
                $code = $put->status === 409 ? 'command_conflict' : 'command_rejected';

                foreach ($chunk as $offerId) {
                    $results[] = $put->status === 409 ? PushItemResult::retryable($offerId, $code) : PushItemResult::rejected($offerId, $code);
                }

                continue;
            }

            array_push($results, ...$this->taskResults($access, $kind, $commandId, $chunk));
        }

        return $results;
    }

    /**
     * @param  list<string>  $offerIds
     * @return list<PushItemResult>
     *
     * @throws ConnectorFailure
     */
    private function taskResults(ConnectionAccess $access, string $kind, string $commandId, array $offerIds): array
    {
        $body = $this->client->get($access, '/sale/'.$kind.'/'.$commandId.'/tasks', ['limit' => self::BATCH_SIZE, 'offset' => 0])->body;
        $tasks = [];

        foreach (is_array($body['tasks'] ?? null) ? $body['tasks'] : [] as $task) {
            $offer = is_array($task) && is_array($task['offer'] ?? null) ? ($task['offer']['id'] ?? null) : null;

            if (is_string($offer)) {
                $tasks[$offer] = $task;
            }
        }

        $results = [];

        foreach ($offerIds as $offerId) {
            $task = $tasks[$offerId] ?? null;
            $status = is_array($task) ? ($task['status'] ?? null) : null;

            $results[] = match ($status) {
                'SUCCESS' => PushItemResult::ok($offerId),
                'FAIL' => PushItemResult::rejected($offerId, $this->errorCode($task)),
                default => PushItemResult::retryable($offerId, $task === null ? 'task_missing' : 'command_pending'),
            };
        }

        return $results;
    }

    /**
     * @param  array<mixed>  $task
     */
    private function errorCode(array $task): string
    {
        $errors = is_array($task['errors'] ?? null) ? array_values($task['errors']) : [];
        $code = is_array($errors[0] ?? null) ? ($errors[0]['code'] ?? null) : null;

        return is_string($code) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $code) === 1 ? $code : 'task_failed';
    }

    private function amount(int $minor, string $currency): ?string
    {
        try {
            $digits = Currency::of($currency)->fractionDigits;

            return (string) BigDecimal::of($minor)->dividedBy(BigDecimal::of(10)->power($digits), $digits, RoundingMode::HalfUp);
        } catch (MathException|Throwable) {
            return null;
        }
    }

    private function product(mixed $offer): RemoteProduct
    {
        $id = is_array($offer) ? ($offer['id'] ?? null) : null;
        $name = is_array($offer) ? ($offer['name'] ?? null) : null;

        if (! is_array($offer) || ! is_string($id) || $id === '' || ! is_string($name)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $available = is_array($offer['stock'] ?? null) ? ($offer['stock']['available'] ?? null) : null;
        $price = is_array($offer['sellingMode'] ?? null) && is_array($offer['sellingMode']['price'] ?? null) ? $offer['sellingMode']['price'] : [];
        $sku = is_array($offer['external'] ?? null) ? ($offer['external']['id'] ?? null) : null;

        return new RemoteProduct(
            externalId: $id,
            externalParentId: null,
            sku: is_string($sku) && $sku !== '' ? $sku : null,
            name: $name,
            stockManaged: true,
            stockQuantity: is_int($available) ? (string) $available : null,
            priceMinor: $this->minor($price),
        );
    }

    /**
     * @param  array<mixed>  $price
     */
    private function minor(array $price): ?int
    {
        $amount = $price['amount'] ?? null;
        $currency = $price['currency'] ?? null;

        if (! is_string($amount) || ! is_string($currency)) {
            return null;
        }

        try {
            return BigDecimal::of($amount)->multipliedBy(BigDecimal::of(10)->power(Currency::of($currency)->fractionDigits))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException|Throwable) {
            return null;
        }
    }
}
