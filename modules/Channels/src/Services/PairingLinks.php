<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\AuthorizeLinkConnector;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class PairingLinks
{
    public const string METHOD = 'authorize';

    public const int LIFETIME_MINUTES = 10;

    public const int MAX_FAILED_ATTEMPTS = 5;

    public const string CALLBACK_PATH = '/api/channels/v1/pairing/authorize-callback';

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorRegistry $registry,
        private OutboundTargets $urls,
        private ManagesTenantContext $tenants,
        private TenantContext $tenantContext,
        private Connections $connections,
    ) {}

    public function issue(int $connectionId): PairingLink
    {
        $this->gate->authorize(Connections::FLAG, Connections::MANAGE);

        $connection = $this->load($this->currentTenantId(), $connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
        $connector = $this->registry->get($connection->connector);

        if (! $connector instanceof AuthorizeLinkConnector) {
            throw InvalidChannelOperation::because('pairing_link_unsupported');
        }

        if (! in_array($connection->status, [ConnectionStatus::Pending, ConnectionStatus::Paired, ConnectionStatus::AuthFailed], true)) {
            throw InvalidChannelOperation::because('invalid_transition');
        }

        $callback = rtrim((string) config('app.url'), '/').self::CALLBACK_PATH;

        if (! str_starts_with($callback, 'https://')) {
            throw InvalidChannelOperation::because('callback_not_https');
        }

        $target = $this->urls->target($connection->base_url);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = CarbonImmutable::now()->addMinutes(self::LIFETIME_MINUTES);

        DB::transaction(function () use ($connection, $token, $expiresAt): void {
            Connection::query()->where('tenant_id', $connection->tenant_id)->lockForUpdate()->find($connection->id);

            DB::table('channels_pairings')
                ->where('tenant_id', $connection->tenant_id)
                ->where('connection_id', $connection->id)
                ->where('method', self::METHOD)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now(), 'updated_at' => now()]);

            DB::table('channels_pairings')->insert([
                'tenant_id' => $connection->tenant_id,
                'connection_id' => $connection->id,
                'code_hash' => self::hash($token),
                'method' => self::METHOD,
                'expires_at' => $expiresAt,
                'failed_attempts' => 0,
                'created_by' => Auth::id() === null ? null : (int) Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return new PairingLink(
            $connector->authorizeUrl($target->url, $token, $callback, route('channels.connections.show', $connection->id)),
            $expiresAt,
        );
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function redeem(#[SensitiveParameter] mixed $token, #[SensitiveParameter] array $payload): bool
    {
        if (! is_string($token) || preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return false;
        }

        $pairing = DB::table('channels_pairings')->where('code_hash', self::hash($token))->where('method', self::METHOD)->first();

        if ($pairing === null) {
            return false;
        }

        return (bool) $this->tenants->runAs((int) $pairing->tenant_id, fn (): bool => $this->consume((int) $pairing->id, (string) $pairing->tenant_id, (int) $pairing->connection_id, $payload));
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function consume(int $pairingId, string $tenantId, int $connectionId, array $payload): bool
    {
        try {
            $this->gate->assert(Connections::FLAG);
        } catch (InvalidChannelOperation) {
            return false;
        }

        $connection = $this->load($tenantId, $connectionId);

        if ($connection === null) {
            return false;
        }

        try {
            $connector = $this->registry->get($connection->connector);
        } catch (InvalidChannelOperation) {
            return false;
        }

        if (! $connector instanceof AuthorizeLinkConnector) {
            return false;
        }

        $credentials = $connector->credentialsFromCallback($payload);

        if ($credentials === null) {
            DB::table('channels_pairings')->where('id', $pairingId)->whereNull('consumed_at')->increment('failed_attempts');

            return false;
        }

        try {
            return DB::transaction(function () use ($pairingId, $connectionId, $credentials): bool {
                $claimed = DB::table('channels_pairings')
                    ->where('id', $pairingId)
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->where('failed_attempts', '<', self::MAX_FAILED_ATTEMPTS)
                    ->update(['consumed_at' => now(), 'updated_at' => now()]);

                if ($claimed !== 1) {
                    return false;
                }

                $this->connections->pairFromAuthorization($connectionId, $credentials);

                return true;
            });
        } catch (InvalidChannelOperation) {
            return false;
        }
    }

    private function currentTenantId(): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(Connection::class);
        }

        return $tenantId;
    }

    private function load(string $tenantId, int $connectionId): ?Connection
    {
        return Connection::query()->where('tenant_id', $tenantId)->whereKey($connectionId)->first();
    }

    private static function hash(#[SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', 'channels-pairing|'.$token, (string) config('app.key'));
    }
}
