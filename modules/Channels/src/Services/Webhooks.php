<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Contracts\RemoteWebhook;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class Webhooks
{
    public const string FLAG = 'channels.orders';

    public const int OVERLAP_SECONDS = 86_400;

    public const int REMINDER_DAYS = 180;

    public function __construct(
        private ChannelsGate $gate,
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private ConnectorRegistry $registry,
        private OutboundTargets $urls,
        private NoticeSender $notices,
        private ManagesTenantContext $tenants,
    ) {}

    /**
     * @return list<string>
     */
    public static function secretsOf(Connection $connection): array
    {
        $stored = $connection->webhook_secrets ?? [];
        $secrets = [];

        if (is_string($stored['current'] ?? null) && $stored['current'] !== '') {
            $secrets[] = $stored['current'];
        }

        if (is_string($stored['previous'] ?? null) && $stored['previous'] !== '' && (int) ($stored['previous_until'] ?? 0) > now()->getTimestamp()) {
            $secrets[] = $stored['previous'];
        }

        return $secrets;
    }

    public function enable(int $connectionId): void
    {
        Gate::authorize(Connections::MANAGE);

        if (! $this->features->active(self::FLAG) || ! $this->entitlements->hasModule(ChannelsGate::MODULE)) {
            return;
        }

        $key = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));

        $connection = DB::transaction(function () use ($connectionId, $key, $secret): ?Connection {
            $locked = Connection::query()->lockForUpdate()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

            if ($locked->status !== ConnectionStatus::Active || $locked->webhook_key_hash !== null || ! $this->registry->get($locked->connector)->capabilities()->supportsWebhooks) {
                return null;
            }

            $locked->forceFill([
                'webhook_key_hash' => hash('sha256', $key),
                'webhook_secrets' => ['current' => $secret, 'previous' => null, 'previous_until' => null],
            ])->save();

            return $locked;
        });

        if ($connection === null) {
            return;
        }

        try {
            $hooks = $this->register($connection, $key, $secret);
        } catch (ConnectorFailure|InvalidChannelOperation) {
            $this->unregistered($connectionId);
            $this->warn($connectionId, 'webhook_registration_failed');
            $this->notices->send($connection->tenant_id, $connectionId, 'webhook_registration_failed', ['name' => $connection->name]);

            return;
        }

        $this->remember($connectionId, $hooks, rotated: false);
        $this->announce($connection, 'webhooks_registered');
    }

    public function disable(int $connectionId): void
    {
        Gate::authorize(Connections::MANAGE);

        $connection = Connection::query()->find($connectionId);

        if ($connection === null || $connection->status === ConnectionStatus::Revoked) {
            return;
        }

        $ids = $this->idsOf($connection);

        if ($ids === []) {
            return;
        }

        try {
            $this->registry->get($connection->connector)->removeWebhooks($connection->access($this->urls->target($connection->base_url)), $ids);
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return;
        }
    }

    public function rotate(int $connectionId): void
    {
        $this->gate->authorize(self::FLAG, Connections::MANAGE);
        $this->rotateNow($connectionId);
    }

    public function repair(int $connectionId): bool
    {
        if (Auth::check()) {
            $this->gate->authorize(self::FLAG, Connections::MANAGE);
        } else {
            $this->gate->assert(self::FLAG);
        }

        try {
            $this->rotateNow($connectionId);
        } catch (InvalidChannelOperation) {
            return false;
        }

        return true;
    }

    private function rotateNow(int $connectionId): void
    {
        $key = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));

        $saved = DB::transaction(function () use ($connectionId, $key, $secret): array {
            $locked = Connection::query()->lockForUpdate()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

            if (! in_array($locked->status, [ConnectionStatus::Active, ConnectionStatus::Degraded, ConnectionStatus::Paused], true) || $locked->webhook_key_hash === null) {
                throw InvalidChannelOperation::because('webhooks_not_registered');
            }

            $stored = $locked->webhook_secrets ?? [];

            if ($locked->webhook_previous_key_hash !== null && (int) ($stored['previous_until'] ?? 0) > now()->getTimestamp()) {
                throw InvalidChannelOperation::because('rotation_in_progress');
            }

            $saved = [
                'key_hash' => $locked->webhook_key_hash,
                'previous_hash' => $locked->webhook_previous_key_hash,
                'secrets' => $stored,
                'ids' => $this->idsOf($locked),
            ];

            $locked->forceFill([
                'webhook_previous_key_hash' => $locked->webhook_key_hash,
                'webhook_key_hash' => hash('sha256', $key),
                'webhook_secrets' => [
                    'current' => $secret,
                    'previous' => is_string($stored['current'] ?? null) ? $stored['current'] : null,
                    'previous_until' => now()->getTimestamp() + self::OVERLAP_SECONDS,
                ],
            ])->save();

            return $saved;
        });

        $connection = Connection::query()->findOrFail($connectionId);
        $owned = $this->ownedIds($connection, array_values(array_filter([$saved['key_hash'], $saved['previous_hash']], static fn (mixed $hash): bool => is_string($hash) && $hash !== '')));

        try {
            $hooks = $this->register($connection, $key, $secret);
        } catch (ConnectorFailure|InvalidChannelOperation) {
            Connection::query()->find($connectionId)?->forceFill([
                'webhook_key_hash' => $saved['key_hash'],
                'webhook_previous_key_hash' => null,
                'webhook_secrets' => $saved['secrets'],
            ])->save();
            $this->warn($connectionId, 'webhook_rotation_failed');
            $this->notices->send($connection->tenant_id, $connectionId, 'webhook_rotation_failed', ['name' => $connection->name]);

            throw InvalidChannelOperation::because('webhook_rotation_failed');
        }

        $stale = $this->removeQuietly($connection, array_values(array_unique([...$saved['ids'], ...$owned])));
        $this->remember($connectionId, $hooks, rotated: true, stale: $stale);
        $this->announce($connection, 'webhooks_rotated');
    }

    public function pruneExpired(): int
    {
        $pruned = 0;

        $this->tenants->forEachTenant(function () use (&$pruned): void {
            foreach (Connection::query()->whereNotNull('webhook_previous_key_hash')->get() as $connection) {
                $stored = $connection->webhook_secrets ?? [];

                if ((int) ($stored['previous_until'] ?? 0) > now()->getTimestamp()) {
                    continue;
                }

                $connection->forceFill([
                    'webhook_previous_key_hash' => null,
                    'webhook_secrets' => ['current' => $stored['current'] ?? null, 'previous' => null, 'previous_until' => null],
                ])->save();
                $pruned++;
            }
        });

        return $pruned;
    }

    /**
     * @return list<RemoteWebhook>
     *
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    private function register(Connection $connection, string $key, string $secret): array
    {
        return $this->registry->get($connection->connector)->registerWebhooks(
            $connection->access($this->urls->target($connection->base_url)),
            url('/api/channels/v1/hooks/'.$key),
            $secret,
        );
    }

    /**
     * @param  list<string>  $keyHashes
     * @return list<string>
     */
    private function ownedIds(Connection $connection, array $keyHashes): array
    {
        if ($keyHashes === []) {
            return [];
        }

        try {
            $remote = $this->registry->get($connection->connector)->listWebhooks($connection->access($this->urls->target($connection->base_url)));
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return [];
        }

        $prefix = url('/api/channels/v1/hooks/');
        $owned = [];

        foreach ($remote as $hook) {
            if ($hook->deliveryUrl === null || ! str_starts_with($hook->deliveryUrl, $prefix)) {
                continue;
            }

            if (in_array(hash('sha256', substr($hook->deliveryUrl, strlen($prefix))), $keyHashes, true)) {
                $owned[] = $hook->externalId;
            }
        }

        return $owned;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function removeQuietly(Connection $connection, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            $this->registry->get($connection->connector)->removeWebhooks($connection->access($this->urls->target($connection->base_url)), $ids);
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return $ids;
        }

        return [];
    }

    /**
     * @param  list<RemoteWebhook>  $hooks
     * @param  list<string>  $stale
     */
    private function remember(int $connectionId, array $hooks, bool $rotated, array $stale = []): void
    {
        DB::transaction(function () use ($connectionId, $hooks, $rotated, $stale): void {
            $locked = Connection::query()->lockForUpdate()->find($connectionId);

            if ($locked === null) {
                return;
            }

            $settings = $locked->settings ?? [];
            $previous = is_array($settings['webhooks'] ?? null) ? $settings['webhooks'] : [];
            $now = now()->toIso8601String();

            $settings['webhooks'] = [
                'ids' => array_map(static fn (RemoteWebhook $hook): string => $hook->externalId, $hooks),
                'stale_ids' => $stale,
                'registered_at' => $rotated ? ($previous['registered_at'] ?? $now) : $now,
                'rotated_at' => $rotated ? $now : null,
                'warning' => null,
            ];

            $locked->forceFill(['settings' => $settings])->save();
        });
    }

    private function unregistered(int $connectionId): void
    {
        Connection::query()->whereKey($connectionId)->update(['webhook_key_hash' => null, 'webhook_secrets' => null]);
    }

    private function warn(int $connectionId, string $warning): void
    {
        DB::transaction(function () use ($connectionId, $warning): void {
            $locked = Connection::query()->lockForUpdate()->find($connectionId);

            if ($locked === null) {
                return;
            }

            $settings = $locked->settings ?? [];
            $webhooks = is_array($settings['webhooks'] ?? null) ? $settings['webhooks'] : [];
            $webhooks['warning'] = $warning;
            $settings['webhooks'] = $webhooks;
            $locked->forceFill(['settings' => $settings])->save();
        });
    }

    /**
     * @return list<string>
     */
    private function idsOf(Connection $connection): array
    {
        $webhooks = $connection->settings['webhooks'] ?? [];
        $ids = is_array($webhooks) && is_array($webhooks['ids'] ?? null) ? $webhooks['ids'] : [];

        return array_values(array_filter(array_map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '', $ids), static fn (string $id): bool => $id !== ''));
    }

    private function announce(Connection $connection, string $action): void
    {
        event(new ConnectionChanged(
            tenantId: $connection->tenant_id,
            connectionId: $connection->id,
            action: $action,
            connector: $connection->connector,
            status: $connection->status->value,
            mode: $connection->mode->value,
            reason: null,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
