<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\ConnectorSessions;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ConnectorFeatureGateTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connector->requiredFlag = 'channels.stock-sync';
    }

    private function reasonOf(callable $call): string
    {
        try {
            $call();
        } catch (InvalidChannelOperation $exception) {
            return $exception->reason;
        }

        $this->fail('The call was not refused.');
    }

    public function test_a_connection_of_a_flagged_connector_needs_its_flag(): void
    {
        $reason = $this->reasonOf(fn () => $this->app->make(Connections::class)->create('fake', 'Flagged', 'https://shop.example.com'));

        $this->assertSame('feature_disabled', $reason);
        $this->assertSame(0, $this->connectionCount());

        $this->enableFeature('channels.stock-sync');
        $this->app->make(Connections::class)->create('fake', 'Flagged', 'https://shop.example.com');

        $this->assertSame(1, $this->connectionCount());
    }

    public function test_an_existing_connection_stops_when_the_flag_is_switched_off(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);

        $reason = $this->reasonOf(fn () => $this->app->make(ConnectorSessions::class)->open($connection->id, [ConnectionStatus::Active]));
        $this->assertSame('feature_disabled', $reason);

        $this->enableFeature('channels.stock-sync');
        $this->assertSame($connection->id, $this->sessionConnectionId($connection->id));
    }

    public function test_a_connector_without_a_flag_requirement_is_unaffected(): void
    {
        $this->connector->requiredFlag = null;

        $this->app->make(Connections::class)->create('fake', 'Plain', 'https://shop.example.com');

        $this->assertSame(1, $this->connectionCount());
    }

    private function sessionConnectionId(int $id): int
    {
        $this->app->make(ConnectorSessions::class)->open($id, [ConnectionStatus::Active]);

        return $id;
    }

    private function connectionCount(): int
    {
        return DB::table('channels_connections')->count();
    }
}
