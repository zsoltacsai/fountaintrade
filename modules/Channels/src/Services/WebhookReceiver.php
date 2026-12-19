<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Jobs\ProcessInboundEvent;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Channels\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class WebhookReceiver
{
    public const int MAX_BODY_BYTES = 1_048_576;

    public const int WINDOW_SECONDS = 300;

    private const int FAILURE_THRESHOLD = 5;

    private const int FAILURE_WINDOW_SECONDS = 600;

    private const int NOTICE_INTERVAL_SECONDS = 3600;

    public function __construct(
        private ManagesTenantContext $tenants,
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private ConnectorRegistry $registry,
        private NoticeSender $notices,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, string>  $headers
     */
    public function receive(string $key, string $rawBody, array $headers): WebhookOutcome
    {
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            return WebhookOutcome::TooLarge;
        }

        if ($this->isCreationPing($rawBody, $headers)) {
            return WebhookOutcome::Ping;
        }

        if (preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            return $this->unknown($rawBody, $headers);
        }

        $hash = hash('sha256', $key);
        $connection = Connection::query()->withoutGlobalScopes()
            ->where(static fn ($query) => $query->where('webhook_key_hash', $hash)->orWhere('webhook_previous_key_hash', $hash))
            ->first();

        if ($connection === null) {
            return $this->unknown($rawBody, $headers);
        }

        return $this->tenants->runAs($connection->tenant_id, fn (): WebhookOutcome => $this->handle($connection, $rawBody, $headers));
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function handle(Connection $connection, string $rawBody, array $headers): WebhookOutcome
    {
        if (! $this->features->active(Webhooks::FLAG) || ! $this->entitlements->hasModule(ChannelsGate::MODULE)) {
            return $this->unknown($rawBody, $headers);
        }

        try {
            $connector = $this->registry->get($connection->connector);

            if ($connector instanceof RequiresFeature && $connector->featureFlag() !== null && ! $this->features->active($connector->featureFlag())) {
                return $this->unknown($rawBody, $headers);
            }

            $notice = $this->verify($connection->connector, $rawBody, $headers, Webhooks::secretsOf($connection));
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return WebhookOutcome::Ignored;
        }

        if ($notice === null || ! $this->fresh($connection, $notice, $connector->capabilities()->signatureHasTimestamp, $connector->capabilities()->signatureHasNonce)) {
            $this->signatureFailed($connection);

            return WebhookOutcome::InvalidSignature;
        }

        return $this->record($connection, $notice);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function isCreationPing(string $rawBody, array $headers): bool
    {
        return preg_match('/^webhook_id=\d{1,12}$/', $rawBody) === 1
            && str_starts_with(strtolower($headers['content-type'] ?? ''), 'application/x-www-form-urlencoded');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function unknown(string $rawBody, array $headers): WebhookOutcome
    {
        $keys = $this->registry->keys();
        sort($keys);

        try {
            foreach ($keys as $key) {
                if ($this->registry->get($key)->capabilities()->supportsWebhooks) {
                    $this->verify($key, $rawBody, $headers, [bin2hex(random_bytes(32))]);

                    break;
                }
            }
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return WebhookOutcome::NotFound;
        }

        return WebhookOutcome::NotFound;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $secrets
     *
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    private function verify(string $connectorKey, string $rawBody, array $headers, array $secrets): ?InboundNotice
    {
        return $this->registry->get($connectorKey)->verifyWebhook($rawBody, $headers, $secrets);
    }

    private function fresh(Connection $connection, InboundNotice $notice, bool $timestamped, bool $nonced): bool
    {
        if ($timestamped && ($notice->signedAt === null || abs(now()->getTimestamp() - $notice->signedAt) > self::WINDOW_SECONDS)) {
            return false;
        }

        if ($nonced) {
            if ($notice->nonce === null || $notice->nonce === '') {
                return false;
            }

            return Cache::add('channels:webhook-nonce:'.$connection->id.':'.hash('sha256', $notice->nonce), 1, self::WINDOW_SECONDS * 2);
        }

        return true;
    }

    private function record(Connection $connection, InboundNotice $notice): WebhookOutcome
    {
        $now = now();
        $deliveryId = mb_substr($notice->deliveryId, 0, 190);

        $inserted = DB::table('channels_inbound_events')->insertOrIgnore([
            'tenant_id' => $connection->tenant_id,
            'connection_id' => $connection->id,
            'source' => 'webhook',
            'delivery_id' => $deliveryId,
            'body_hash' => $notice->payloadHash,
            'topic' => mb_substr($notice->topic, 0, 64),
            'resource_type' => mb_substr($notice->resourceType, 0, 32),
            'external_id' => mb_substr($notice->externalId, 0, 64),
            'status' => InboundEvent::RECEIVED,
            'received_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $row = DB::table('channels_inbound_events')
            ->where('connection_id', $connection->id)
            ->where('delivery_id', $deliveryId)
            ->first(['id', 'status']);

        if ($row === null) {
            return WebhookOutcome::Duplicate;
        }

        if ($inserted === 0 && $row->status !== InboundEvent::RECEIVED) {
            return WebhookOutcome::Duplicate;
        }

        $this->enqueue($connection->tenant_id, (int) $row->id);

        return $inserted === 0 ? WebhookOutcome::Duplicate : WebhookOutcome::Accepted;
    }

    private function enqueue(int $tenantId, int $eventId): void
    {
        try {
            ProcessInboundEvent::dispatch($tenantId, $eventId);
        } catch (Throwable $exception) {
            $this->logger->error('channels.inbound_enqueue_failed', ['tenant_id' => $tenantId, 'error' => $exception::class]);
        }
    }

    private function signatureFailed(Connection $connection): void
    {
        $key = 'channels:webhook-bad-signature:'.$connection->id;
        Cache::add($key, 0, self::FAILURE_WINDOW_SECONDS);
        $failures = (int) Cache::increment($key);

        if ($failures < self::FAILURE_THRESHOLD || ! Cache::add($key.':notified', 1, self::NOTICE_INTERVAL_SECONDS)) {
            return;
        }

        event(new ConnectionChanged(
            tenantId: $connection->tenant_id,
            connectionId: $connection->id,
            action: 'webhook_signature_failed',
            connector: $connection->connector,
            status: $connection->status->value,
            mode: $connection->mode->value,
            reason: null,
            actorId: null,
            occurredAt: now()->toImmutable(),
        ));

        $this->notices->send($connection->tenant_id, $connection->id, 'webhook_signature_failed', ['name' => $connection->name]);
    }
}
