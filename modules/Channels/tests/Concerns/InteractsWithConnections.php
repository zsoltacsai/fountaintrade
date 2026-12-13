<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Concerns;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Security\HostResolver;
use FountainTrade\Channels\Tests\Support\FakeConnector;

trait InteractsWithConnections
{
    protected FakeConnector $connector;

    protected FakeHostResolver $resolver;

    protected function prepareConnections(?StoreScenario $scenario = null): void
    {
        $this->resolver = new FakeHostResolver(['shop.example.com' => ['93.184.216.34'], 'other.example.com' => ['93.184.216.35']]);
        $this->app->instance(HostResolver::class, $this->resolver);

        $this->connector = new FakeConnector($scenario ?? new StoreScenario);
        $this->app->make(ConnectorRegistry::class)->register('fake', $this->connector);

        $this->enableFeature('channels.connections');
    }

    protected function connectionIn(ConnectionStatus $status, string $name = 'Main shop'): Connection
    {
        $connection = Connection::query()->create([
            'connector' => 'fake',
            'name' => $name,
            'status' => $status,
            'mode' => 'shadow',
            'base_url' => 'https://shop.example.com',
        ]);

        if (! in_array($status, [ConnectionStatus::Pending, ConnectionStatus::Revoked], true)) {
            $connection->forceFill([
                'credentials' => ['api_key' => 'key-canary-1234', 'api_secret' => 'secret-canary-5678'],
                'credentials_fingerprint' => '…1234',
                'credentials_recorded_at' => now(),
                'last_verified_at' => $status === ConnectionStatus::Paired ? null : now(),
            ])->save();
        }

        return $connection;
    }

    /**
     * @return array<string, string>
     */
    protected function credentials(): array
    {
        return ['api_key' => 'key-canary-1234', 'api_secret' => 'secret-canary-5678'];
    }
}
