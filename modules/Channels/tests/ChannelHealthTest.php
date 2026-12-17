<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ChannelHealth;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ChannelHealthTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    public function test_the_report_counts_the_connections_of_every_tenant_without_the_revoked_ones(): void
    {
        [$tenantA] = $this->tenantWithMember();
        [$tenantB] = $this->tenantWithMember();
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenantA, function (): void {
            $this->connectionIn(ConnectionStatus::Active, 'A1');
            $this->connectionIn(ConnectionStatus::AuthFailed, 'A2');
            $this->connectionIn(ConnectionStatus::Revoked, 'A3');
        });
        $context->runAs($tenantB, function (): void {
            $this->connectionIn(ConnectionStatus::Active, 'B1');
            $this->connectionIn(ConnectionStatus::Degraded, 'B2');
        });

        $report = $this->app->make(ChannelHealth::class)->report();

        $this->assertSame(4, $report->total);
        $this->assertSame(2, $report->byStatus['active']);
        $this->assertSame(1, $report->byStatus['auth_failed']);
        $this->assertSame(1, $report->byStatus['degraded']);
        $this->assertArrayNotHasKey('revoked', $report->byStatus);
        $this->assertSame(4, $report->shadow);
        $this->assertSame(0, $report->live);
    }

    public function test_a_connection_degraded_for_longer_than_the_threshold_is_reported(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function (): void {
            $this->connectionIn(ConnectionStatus::Degraded, 'old')->forceFill(['degraded_since' => now()->subHours(25)])->save();
            $this->connectionIn(ConnectionStatus::Degraded, 'fresh')->forceFill(['degraded_since' => now()->subHours(2)])->save();
            $this->connectionIn(ConnectionStatus::Degraded, 'unknown');
        });

        $report = $this->app->make(ChannelHealth::class)->report();

        $this->assertSame(1, $report->degradedTooLong);
        $this->assertSame(24, $report->degradedAfterHours);
    }

    public function test_an_empty_platform_reports_zeros(): void
    {
        $report = $this->app->make(ChannelHealth::class)->report();

        $this->assertSame(0, $report->total);
        $this->assertSame([], $report->byStatus);
        $this->assertSame(0, $report->degradedTooLong);
        $this->assertSame(0, Connection::query()->withoutGlobalScopes()->count());
    }
}
