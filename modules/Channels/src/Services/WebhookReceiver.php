<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InboundNotice;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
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
    ) {}

    /**
     * @param  array<string, string>  $headers
     */
    public function receive(string $key, string $rawBody, array $headers): WebhookOutcome
    {
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            return WebhookOutcome::TooLarge;
        }

        if (preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            return WebhookOutcome::NotFound;
        }

        $hash = hash('sha256', $key);
        $connection = Connection::query()->withoutGlobalScopes()
            ->where(static fn ($query) => $query->where('webhook_key_hash', $hash)->orWhere('webhook_previous_key_hash', $hash))
            ->first();

        if ($connection === null) {
            return WebhookOutcome::NotFound;
        }

        return $this->tenants->runAs($connection->tenant_id, fn (): WebhookOutcome => $this->handle($connection, $rawBody, $headers));
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function handle(Connection $connection, string $rawBody, array $headers): WebhookOutcome
    {
        if (! $this->features->active(Webhooks::FLAG) || ! $this->entitlements->hasModule(ChannelsGate::MODULE)) {
            return WebhookOutcome::NotFound;
        }

        if (preg_match('/^webhook_id=\d{1,12}$/', $rawBody) === 1) {
            return WebhookOutcome::Ping;
        }

        try {
            $connector = $this->registry->get($connection->connector);
            $notice = $connector->verifyWebhook($rawBody, $headers, Webhooks::secretsOf($connection));
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return WebhookOutcome::Ignored;
        }

        if ($notice === null || ! $this->fresh($connection, $notice, $connector->capabilities()->signatureHasTimestamp, $connector->capabilities()->signatureHasNonce)) {
            $this->signatureFailed($connection);

            return WebhookOutcome::InvalidSignature;
        }

        return $this->record($connection, $notice);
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

        if ($inserted === 0) {
            return WebhookOutcome::Duplicate;
        }

        $eventId = DB::table('channels_inbound_events')
            ->where('connection_id', $connection->id)
            ->where('delivery_id', $deliveryId)
            ->where('body_hash', $notice->payloadHash)
            ->value('id');

        if ($eventId !== null) {
            ProcessInboundEvent::dispatch($connection->tenant_id, (int) $eventId);
        }

        return WebhookOutcome::Accepted;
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
