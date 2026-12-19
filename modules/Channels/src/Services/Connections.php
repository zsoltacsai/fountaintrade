<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Contracts\RequiresFeature;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class Connections
{
    public const string FLAG = 'channels.connections';

    public const string LIMIT = 'webshop_channels';

    public const string VIEW = 'channels.connections.view';

    public const string MANAGE = 'channels.connections.manage';

    public const string SETTINGS = 'channels.settings.manage';

    public const array PAUSE_REASONS = ['manual', 'maintenance'];

    public const array REVOKE_REASONS = ['no_longer_used', 'store_changed', 'security', 'other'];

    private const int MAX_NAME_LENGTH = 120;

    private const int MAX_CREDENTIAL_LENGTH = 255;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorRegistry $registry,
        private OutboundTargets $urls,
        private Entitlements $entitlements,
        private TenantContext $tenantContext,
        private Webhooks $webhooks,
    ) {}

    /**
     * @return list<ConnectionDetail>
     */
    public function all(): array
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        return array_values(Connection::query()->orderBy('id')->get()->map(static fn (Connection $connection): ConnectionDetail => ConnectionDetail::of($connection))->all());
    }

    public function get(int $id): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        return ConnectionDetail::of($this->find($id));
    }

    public function create(string $connector, string $name, string $baseUrl): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        $resolved = $this->registry->get($connector);

        if ($resolved instanceof RequiresFeature && $resolved->featureFlag() !== null) {
            $this->gate->assert($resolved->featureFlag());
        }

        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw InvalidChannelOperation::because('invalid_name');
        }

        $target = $this->urls->target($baseUrl);

        return ConnectionDetail::of(DB::transaction(function () use ($connector, $name, $target): Connection {
            DB::table('tenants')->where('id', $this->tenantContext->currentTenantId())->lockForUpdate()->first();

            $existing = Connection::query()->where('status', '!=', ConnectionStatus::Revoked->value)->count();

            try {
                $this->entitlements->assertWithinLimit(self::LIMIT, $existing + 1);
            } catch (LimitExceeded) {
                throw InvalidChannelOperation::because('limit_exceeded');
            }

            $connection = Connection::query()->create([
                'connector' => $connector,
                'name' => $name,
                'status' => ConnectionStatus::Pending,
                'mode' => ConnectionMode::Shadow,
                'base_url' => $target->url,
                'created_by' => Auth::id(),
            ]);

            $this->announce($connection, 'created');

            return $connection;
        }));
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function pair(int $id, array $credentials): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        $connection = $this->find($id);
        $this->assertStatus($connection, [ConnectionStatus::Pending, ConnectionStatus::Paired, ConnectionStatus::AuthFailed]);

        $clean = $this->cleanCredentials($connection->connector, $credentials);
        $this->urls->target($connection->base_url);

        return ConnectionDetail::of($this->storeCredentials($id, $clean));
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function pairFromAuthorization(int $id, array $credentials): ConnectionDetail
    {
        $this->gate->assert(self::FLAG);

        $connection = $this->find($id);
        $this->assertStatus($connection, [ConnectionStatus::Pending, ConnectionStatus::Paired, ConnectionStatus::AuthFailed]);

        $clean = $this->cleanCredentials($connection->connector, $credentials);
        $this->urls->target($connection->base_url);

        return ConnectionDetail::of($this->storeCredentials($id, $clean));
    }

    /**
     * @param  array<string, string>  $clean
     */
    private function storeCredentials(int $id, array $clean): Connection
    {
        return DB::transaction(function () use ($id, $clean): Connection {
            $locked = $this->lock($id);
            $this->assertStatus($locked, [ConnectionStatus::Pending, ConnectionStatus::Paired, ConnectionStatus::AuthFailed]);

            $locked->forceFill([
                'credentials' => $clean,
                'credentials_fingerprint' => '…'.substr((string) array_values($clean)[0], -4),
                'credentials_recorded_at' => now(),
                'status' => ConnectionStatus::Paired,
                'last_verified_at' => null,
                'failure_count' => 0,
            ])->save();

            $this->announce($locked, 'paired');

            return $locked;
        });
    }

    public function verify(int $id): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        $connection = $this->find($id);
        $this->assertStatus($connection, [ConnectionStatus::Paired, ConnectionStatus::Active, ConnectionStatus::Degraded]);

        $connector = $this->registry->get($connection->connector);
        $target = $this->urls->target($connection->base_url);
        $recordedAt = $connection->credentials_recorded_at;

        try {
            $profile = $connector->verify($connection->access($target));
        } catch (ConnectorFailure $failure) {
            $this->recordFailure($id, $recordedAt, $failure);

            throw ConnectorFailureMapper::map($failure);
        }

        return ConnectionDetail::of(DB::transaction(function () use ($id, $recordedAt, $profile): Connection {
            $locked = $this->lock($id);

            if ($locked->credentials_recorded_at?->getTimestamp() !== $recordedAt?->getTimestamp()) {
                throw InvalidChannelOperation::because('connection_changed');
            }

            $this->assertStatus($locked, [ConnectionStatus::Paired, ConnectionStatus::Active, ConnectionStatus::Degraded]);

            $recovered = $locked->status === ConnectionStatus::Degraded;

            $locked->forceFill([
                'reported_url' => mb_substr($profile->url, 0, 500),
                'store_currency' => $profile->currencyCode,
                'prices_include_tax' => $profile->pricesIncludeTax,
                'settings' => [...($locked->settings ?? []), 'store_name' => mb_substr($profile->name, 0, 190), 'platform_version' => $profile->platformVersion],
                'last_verified_at' => now(),
                'last_success_at' => now(),
                'failure_count' => 0,
                'status' => $recovered ? ConnectionStatus::Active : $locked->status,
            ])->save();

            $this->announce($locked, $recovered ? 'recovered' : 'verified');

            return $locked;
        }));
    }

    public function confirm(int $id): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        DB::transaction(function () use ($id): Connection {
            $locked = $this->lock($id);

            if ($locked->status === ConnectionStatus::Active) {
                return $locked;
            }

            $this->assertStatus($locked, [ConnectionStatus::Paired]);

            if ($locked->last_verified_at === null) {
                throw InvalidChannelOperation::because('verification_required');
            }

            $locked->forceFill(['status' => ConnectionStatus::Active])->save();
            $this->announce($locked, 'activated');

            return $locked;
        });

        $this->webhooks->enable($id);

        return ConnectionDetail::of($this->find($id));
    }

    public function pause(int $id, string $reason): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::SETTINGS);

        if (! in_array($reason, self::PAUSE_REASONS, true)) {
            throw InvalidChannelOperation::because('invalid_reason');
        }

        return ConnectionDetail::of(DB::transaction(function () use ($id, $reason): Connection {
            $locked = $this->lock($id);

            if ($locked->status === ConnectionStatus::Paused) {
                return $locked;
            }

            $this->assertStatus($locked, [ConnectionStatus::Active, ConnectionStatus::Degraded]);

            $locked->forceFill(['status' => ConnectionStatus::Paused, 'paused_reason' => $reason])->save();
            $this->announce($locked, 'paused', $reason);

            return $locked;
        }));
    }

    public function resume(int $id): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::SETTINGS);

        return ConnectionDetail::of(DB::transaction(function () use ($id): Connection {
            $locked = $this->lock($id);

            if ($locked->status === ConnectionStatus::Active) {
                return $locked;
            }

            $this->assertStatus($locked, [ConnectionStatus::Paused]);

            $locked->forceFill(['status' => ConnectionStatus::Active, 'paused_reason' => null])->save();
            $this->announce($locked, 'resumed');

            return $locked;
        }));
    }

    public function revoke(int $id, string $reason): ConnectionDetail
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        if (! in_array($reason, self::REVOKE_REASONS, true)) {
            throw InvalidChannelOperation::because('invalid_reason');
        }

        $this->webhooks->disable($id);

        return ConnectionDetail::of(DB::transaction(function () use ($id, $reason): Connection {
            $locked = $this->lock($id);

            if ($locked->status === ConnectionStatus::Revoked) {
                return $locked;
            }

            $locked->forceFill([
                'status' => ConnectionStatus::Revoked,
                'credentials' => null,
                'credentials_fingerprint' => null,
                'webhook_secrets' => null,
                'webhook_key_hash' => null,
                'webhook_previous_key_hash' => null,
                'paused_reason' => null,
                'settings' => [...Arr::except($locked->settings ?? [], ['webhooks']), 'revoke_reason' => $reason],
                'revoked_by' => Auth::id(),
                'revoked_at' => now(),
            ])->save();

            $this->announce($locked, 'revoked', $reason);

            return $locked;
        }));
    }

    private function find(int $id): Connection
    {
        return Connection::query()->find($id) ?? throw InvalidChannelOperation::because('connection_not_found');
    }

    private function lock(int $id): Connection
    {
        return Connection::query()->lockForUpdate()->find($id) ?? throw InvalidChannelOperation::because('connection_not_found');
    }

    /**
     * @param  list<ConnectionStatus>  $allowed
     */
    private function assertStatus(Connection $connection, array $allowed): void
    {
        if (! in_array($connection->status, $allowed, true)) {
            throw InvalidChannelOperation::because('invalid_transition');
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, string>
     */
    private function cleanCredentials(string $connector, array $credentials): array
    {
        $fields = $this->registry->get($connector)->capabilities()->credentialFields;
        $clean = [];

        foreach ($fields as $field) {
            $value = $credentials[$field] ?? null;

            if (! is_string($value) || trim($value) === '' || strlen($value) > self::MAX_CREDENTIAL_LENGTH) {
                throw InvalidChannelOperation::because('invalid_credentials');
            }

            $clean[$field] = trim($value);
        }

        if ($clean === [] || array_diff(array_keys($credentials), $fields) !== []) {
            throw InvalidChannelOperation::because('invalid_credentials');
        }

        return $clean;
    }

    private function recordFailure(int $id, ?CarbonImmutable $recordedAt, ConnectorFailure $failure): void
    {
        DB::transaction(function () use ($id, $recordedAt, $failure): void {
            $locked = Connection::query()->lockForUpdate()->find($id);

            if ($locked === null || $locked->credentials_recorded_at?->getTimestamp() !== $recordedAt?->getTimestamp()) {
                return;
            }

            $locked->forceFill(['failure_count' => min(65_000, $locked->failure_count + 1)]);

            if (in_array($failure->reason, [ConnectorFailureReason::Unauthorized, ConnectorFailureReason::Forbidden], true)
                && in_array($locked->status, [ConnectionStatus::Active, ConnectionStatus::Degraded], true)) {
                $locked->forceFill(['status' => ConnectionStatus::AuthFailed]);
                $locked->save();
                $this->announce($locked, 'auth_failed');

                return;
            }

            $locked->save();
        });
    }

    private function announce(Connection $connection, string $action, ?string $reason = null): void
    {
        event(new ConnectionChanged(
            tenantId: $connection->tenant_id,
            connectionId: $connection->id,
            action: $action,
            connector: $connection->connector,
            status: $connection->status->value,
            mode: $connection->mode->value,
            reason: $reason,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
