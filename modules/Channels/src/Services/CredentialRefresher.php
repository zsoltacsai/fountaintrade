<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Contracts\RefreshesCredentials;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class CredentialRefresher
{
    public const int MARGIN_SECONDS = 300;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorRegistry $registry,
        private OutboundTargets $urls,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    public function refreshIfDue(int $connectionId): bool
    {
        $tenantId = $this->tenantId();
        $connection = $this->load($tenantId, $connectionId, false) ?? throw InvalidChannelOperation::because('connection_not_found');
        $connector = $this->registry->get($connection->connector);

        if (! $connector instanceof RefreshesCredentials || ! $this->due($connector, $connection)) {
            return false;
        }

        $this->gate->assert(Connections::FLAG);

        DB::transaction(function () use ($tenantId, $connectionId): void {
            $locked = $this->load($tenantId, $connectionId, true) ?? throw InvalidChannelOperation::because('connection_not_found');
            $connector = $this->registry->get($locked->connector);

            if (! $connector instanceof RefreshesCredentials || ! $this->due($connector, $locked)) {
                return;
            }

            $fresh = $connector->refreshCredentials($locked->access($this->urls->target($locked->base_url)));

            if ($fresh === [] || array_filter($fresh, static fn (mixed $value): bool => ! is_string($value) || $value === '') !== []) {
                throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
            }

            $locked->forceFill(['credentials' => $fresh])->save();

            Log::info('channels.credentials.refreshed', ['connection_id' => $locked->id]);
        });

        return true;
    }

    private function due(RefreshesCredentials $connector, Connection $connection): bool
    {
        $expiresAt = $connector->credentialsExpireAt($connection->access($this->urls->target($connection->base_url)));

        return $expiresAt !== null && $expiresAt->isBefore(CarbonImmutable::now()->addSeconds(self::MARGIN_SECONDS));
    }

    private function load(string $tenantId, int $connectionId, bool $lock): ?Connection
    {
        $query = Connection::query()->where('tenant_id', $tenantId)->whereKey($connectionId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function tenantId(): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Connection::class);
        }

        return $tenantId;
    }
}
