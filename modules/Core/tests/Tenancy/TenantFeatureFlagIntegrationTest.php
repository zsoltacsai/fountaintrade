<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Features\FeatureGatedJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

final class TenantFeatureFlagIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.tenant-feature');
        $this->defineFeature('core.background');
        FeatureGatedJob::$runs = 0;
    }

    public function test_feature_flag_commands_validate_real_tenants_via_tenant_context(): void
    {
        $tenant = Tenant::create(['name' => 'Pilot Shop']);
        $deleted = Tenant::create(['name' => 'Deleted Shop']);
        $deleted->delete();

        $this->command('ft:flag:enable', ['flag' => 'core.tenant-feature', '--tenant' => (string) $tenant->id])
            ->expectsOutputToContain('is now on for [tenant:'.$tenant->id.']')
            ->assertSuccessful();

        $this->command('ft:flag:enable', ['flag' => 'core.tenant-feature', '--tenant' => (string) $deleted->id])
            ->expectsOutputToContain('Tenant ['.$deleted->id.'] does not exist')
            ->assertFailed();

        $this->command('ft:flag:enable', ['flag' => 'core.tenant-feature', '--tenant' => '999999'])
            ->expectsOutputToContain('Tenant [999999] does not exist')
            ->assertFailed();
    }

    public function test_feature_flags_and_queued_jobs_resolve_the_active_real_tenant_context(): void
    {
        config(['queue.default' => 'sync']);

        $tenantA = Tenant::create(['name' => 'Tenant A']);
        $tenantB = Tenant::create(['name' => 'Tenant B']);

        $this->enableFeature('core.tenant-feature', FeatureScope::tenant($tenantA->id));
        $this->enableFeature('core.background', FeatureScope::tenant($tenantA->id));

        $flags = $this->app->make(FeatureFlags::class);
        $manager = $this->app->make(ManagesTenantContext::class);

        $this->assertFalse($flags->active('core.tenant-feature'));

        $manager->runAs($tenantA->id, function () use ($flags): void {
            $this->assertTrue($flags->active('core.tenant-feature'));
            $this->assertSame(['core.background', 'core.tenant-feature'], $flags->enabled());

            FeatureGatedJob::dispatch();
        });

        $this->assertSame(1, FeatureGatedJob::$runs);

        $manager->runAs($tenantB->id, function () use ($flags): void {
            $this->assertFalse($flags->active('core.tenant-feature'));
            $this->assertSame([], $flags->enabled());

            FeatureGatedJob::dispatch();
        });

        $this->assertSame(1, FeatureGatedJob::$runs);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
