<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\FeatureFlagChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use Mockery;
use Tests\TestCase;

final class FeatureFlagCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.alpha', 'Alpha feature');
        $this->defineFeature('core.beta', 'Beta feature');
        $this->app->instance(TenantContext::class, new FakeTenantContext(tenants: ['5']));
    }

    public function test_enable_requires_exactly_one_scope(): void
    {
        $this->command('ft:flag:enable', ['flag' => 'core.alpha'])
            ->expectsOutputToContain('A scope is required')
            ->assertFailed();

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--platform' => true, '--tenant' => '5'])
            ->expectsOutputToContain('exactly one of')
            ->assertFailed();

        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_enable_refuses_an_undefined_flag(): void
    {
        $this->command('ft:flag:enable', ['flag' => 'core.missing', '--platform' => true])
            ->expectsOutputToContain('is not defined')
            ->assertFailed();

        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_enable_refuses_an_unknown_tenant_or_user(): void
    {
        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--tenant' => '6'])
            ->expectsOutputToContain('Tenant [6] does not exist')
            ->assertFailed();

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--user' => '999'])
            ->expectsOutputToContain('User [999] does not exist')
            ->assertFailed();

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--user' => '../1'])
            ->expectsOutputToContain('identifier')
            ->assertFailed();

        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_enable_and_disable_change_the_given_scope_and_are_audited(): void
    {
        $log = Log::spy();
        $user = User::factory()->create();

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--tenant' => '5', '--by' => 'zsolt', '--reason' => 'pilot'])
            ->expectsOutputToContain('is now on for [tenant:5]')
            ->assertSuccessful();

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--tenant' => '5', '--by' => 'zsolt'])
            ->expectsOutputToContain('was already on')
            ->assertSuccessful();

        $this->command('ft:flag:disable', ['flag' => 'core.alpha', '--user' => (string) $user->id, '--by' => 'zsolt'])
            ->expectsOutputToContain('is now off for [user:'.$user->id.']')
            ->assertSuccessful();

        $flags = $this->app->make(FeatureFlags::class);
        $this->assertTrue($flags->active('core.alpha', new FeatureContext('5')));
        $this->assertFalse($flags->active('core.alpha', new FeatureContext('5', $user->id)));
        $this->assertFalse($flags->active('core.alpha', FeatureContext::platform()));

        $log->shouldHaveReceived('notice')->twice()->with('feature_flag.changed', Mockery::type('array'));
        $log->shouldHaveReceived('notice')->with('feature_flag.changed', Mockery::on(fn (array $context): bool => $context['actor'] === 'zsolt'
            && $context['reason'] === 'pilot'
            && str_starts_with($context['source'], 'console@')
            && $context['scope'] === 'tenant'
            && $context['current'] === true));
    }

    public function test_the_default_actor_is_the_operating_system_user(): void
    {
        Event::fake([FeatureFlagChanged::class]);

        $this->command('ft:flag:enable', ['flag' => 'core.alpha', '--platform' => true])->assertSuccessful();

        Event::assertDispatched(FeatureFlagChanged::class, fn (FeatureFlagChanged $event): bool => $event->origin->actor === 'os:'.get_current_user());
    }

    public function test_list_shows_definitions_stored_values_and_undefined_leftovers(): void
    {
        $this->enableFeature('core.alpha');
        $this->enableFeature('core.alpha', FeatureScope::tenant('5'));
        $this->disableFeature('core.alpha', FeatureScope::tenant('6'));
        DB::table('core_feature_flags')->insert([
            'flag' => 'core.retired',
            'scope_type' => 'platform',
            'scope_id' => '',
            'enabled' => true,
        ]);

        $this->command('ft:flag:list', ['--tenant' => '6'])
            ->expectsTable(
                ['Flag', 'Module', 'Since', 'Platform', 'Tenants on/off', 'Users on/off', 'Effective', 'Description'],
                [
                    ['core.alpha', 'core', '-', 'on', '1/1', '0/0', 'off', 'Alpha feature'],
                    ['core.beta', 'core', '-', '-', '0/0', '0/0', 'off', 'Beta feature'],
                    ['core.invitations', 'core', '2.0.0', '-', '0/0', '0/0', 'off', 'Tenant invitation management pages for tenant members.'],
                    ['core.members', 'core', '2.0.0', '-', '0/0', '0/0', 'off', 'Tenant member and custom role management endpoints.'],
                    ['core.tenant-settings', 'core', '2.0.0', '-', '0/0', '0/0', 'off', 'Tenant settings endpoints.'],
                    ['core.retired', '(undefined)', '-', 'on', '0/0', '0/0', 'off', 'Not defined in any module.json; remove with ft:flag:purge --undefined'],
                ],
            )
            ->assertSuccessful();
    }

    public function test_purge_removes_all_scopes_or_one_scope(): void
    {
        $this->enableFeature('core.alpha');
        $this->enableFeature('core.alpha', FeatureScope::tenant('5'));
        $this->enableFeature('core.beta');

        $this->command('ft:flag:purge', ['flags' => ['core.alpha'], '--tenant' => '5'])
            ->expectsOutputToContain('Removed 1 stored value(s) of: core.alpha')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('core_feature_flags')->count());

        $this->command('ft:flag:purge', ['flags' => ['core.alpha', 'core.beta']])
            ->expectsOutputToContain('Removed 2 stored value(s)')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('core_feature_flags')->count());
        $this->assertFalse($this->app->make(FeatureFlags::class)->active('core.beta', FeatureContext::platform()));
    }

    public function test_purge_undefined_removes_only_the_leftovers_of_removed_flags(): void
    {
        $this->enableFeature('core.alpha');
        DB::table('core_feature_flags')->insert([
            ['flag' => 'core.retired', 'scope_type' => 'platform', 'scope_id' => '', 'enabled' => true],
            ['flag' => 'core.retired', 'scope_type' => 'user', 'scope_id' => '3', 'enabled' => false],
        ]);

        $this->command('ft:flag:purge', ['--undefined' => true])
            ->expectsOutputToContain('Removed 2 stored value(s) of: core.retired')
            ->assertSuccessful();

        $this->assertSame(['core.alpha'], DB::table('core_feature_flags')->pluck('flag')->all());

        $this->command('ft:flag:purge', ['--undefined' => true])
            ->expectsOutputToContain('no stored values of undefined')
            ->assertSuccessful();
    }

    public function test_purge_needs_a_target(): void
    {
        $this->command('ft:flag:purge')->expectsOutputToContain('at least one feature flag')->assertFailed();
    }

    public function test_purge_refuses_an_undefined_flag_without_the_undefined_option(): void
    {
        $this->enableFeature('core.alpha');
        DB::table('core_feature_flags')->insert([
            'flag' => 'core.retired',
            'scope_type' => 'platform',
            'scope_id' => '',
            'enabled' => true,
        ]);

        $this->command('ft:flag:purge', ['flags' => ['core.missing']])
            ->expectsOutputToContain('is not defined')
            ->assertFailed();

        $this->command('ft:flag:purge', ['flags' => ['core.alpha', 'core.retired']])
            ->expectsOutputToContain('is not defined')
            ->assertFailed();

        $this->assertSame(2, DB::table('core_feature_flags')->count());
    }

    public function test_list_ignores_rows_with_an_invalid_scope_type(): void
    {
        $this->enableFeature('core.alpha');
        DB::table('core_feature_flags')->insert([
            ['flag' => 'core.alpha', 'scope_type' => 'organization', 'scope_id' => '1', 'enabled' => true],
            ['flag' => 'core.only-invalid', 'scope_type' => 'organization', 'scope_id' => '2', 'enabled' => true],
        ]);

        $this->command('ft:flag:list')
            ->expectsTable(
                ['Flag', 'Module', 'Since', 'Platform', 'Tenants on/off', 'Users on/off', 'Description'],
                [
                    ['core.alpha', 'core', '-', 'on', '0/0', '0/0', 'Alpha feature'],
                    ['core.beta', 'core', '-', '-', '0/0', '0/0', 'Beta feature'],
                    ['core.invitations', 'core', '2.0.0', '-', '0/0', '0/0', 'Tenant invitation management pages for tenant members.'],
                    ['core.members', 'core', '2.0.0', '-', '0/0', '0/0', 'Tenant member and custom role management endpoints.'],
                    ['core.tenant-settings', 'core', '2.0.0', '-', '0/0', '0/0', 'Tenant settings endpoints.'],
                ],
            )
            ->assertSuccessful();
    }

    public function test_purge_in_production_does_nothing_without_force_when_not_interactive(): void
    {
        $this->enableFeature('core.alpha');
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->command('ft:flag:purge', ['flags' => ['core.alpha'], '--no-interaction' => true])->assertFailed();
        $this->assertSame(1, DB::table('core_feature_flags')->count());

        $this->command('ft:flag:purge', ['flags' => ['core.alpha'], '--force' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('core_feature_flags')->count());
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
