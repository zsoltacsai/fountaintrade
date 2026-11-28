<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\FeatureScopeType;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Features\UnknownFeatureFlag;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\FeatureFlagChanged;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Tenancy\CurrentTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

final class FeatureFlagServiceTest extends TestCase
{
    use RefreshDatabase;

    private FeatureChangeOrigin $origin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = new FeatureChangeOrigin('owner', 'console@test', 'rollout');
        $this->defineFeature('core.alpha');
        $this->defineFeature('core.beta');
    }

    public function test_the_default_tenant_context_has_no_tenant(): void
    {
        $context = $this->app->make(TenantContext::class);

        $this->assertInstanceOf(CurrentTenantContext::class, $context);
        $this->assertNull($context->currentTenantId());
        $this->assertFalse($context->exists('1'));
    }

    public function test_every_flag_defined_by_the_installed_modules_is_off_on_a_fresh_installation(): void
    {
        $flags = $this->flags();
        $contexts = [FeatureContext::platform(), new FeatureContext('1'), new FeatureContext('1', '1'), new FeatureContext(null, '1')];

        foreach (array_keys($this->app->make(FeatureCatalog::class)->all()) as $flag) {
            foreach ($contexts as $context) {
                $this->assertFalse($flags->active($flag, $context), sprintf('[%s] must be off for [%s]', $flag, $context->key()));
            }
        }

        foreach ($contexts as $context) {
            $this->assertSame([], $flags->enabled($context));
        }

        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_an_undefined_flag_is_off_and_logs_one_warning(): void
    {
        $log = Log::spy();

        $this->assertFalse($this->flags()->active('core.missing'));
        $this->assertFalse($this->flags()->active('core.missing'));
        $this->assertFalse($this->flags()->defined('core.missing'));

        $log->shouldHaveReceived('warning')->once()->with('feature_flag.undefined', ['flag' => 'core.missing']);
    }

    public function test_an_undefined_flag_cannot_be_switched_on(): void
    {
        try {
            $this->manager()->set('core.missing', FeatureScope::platform(), true, $this->origin);
            $this->fail('An undefined flag was stored.');
        } catch (UnknownFeatureFlag $exception) {
            $this->assertStringContainsString('core.missing', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_the_most_specific_stored_value_wins(): void
    {
        $user = new FeatureContext('10', '20');
        $otherUser = new FeatureContext('10', '21');
        $otherTenant = new FeatureContext('11', '30');

        $this->manager()->set('core.alpha', FeatureScope::platform(), true, $this->origin);

        $this->assertTrue($this->flags()->active('core.alpha', $user));
        $this->assertTrue($this->flags()->active('core.alpha', FeatureContext::platform()));

        $this->manager()->set('core.alpha', FeatureScope::tenant('10'), false, $this->origin);

        $this->assertFalse($this->flags()->active('core.alpha', $user));
        $this->assertFalse($this->flags()->active('core.alpha', $otherUser));
        $this->assertTrue($this->flags()->active('core.alpha', $otherTenant));

        $this->manager()->set('core.alpha', FeatureScope::user('20'), true, $this->origin);

        $this->assertTrue($this->flags()->active('core.alpha', $user));
        $this->assertFalse($this->flags()->active('core.alpha', $otherUser));
        $this->assertSame(['core.alpha'], $this->flags()->enabled($user));
        $this->assertSame([], $this->flags()->enabled($otherUser));
        $this->assertFalse($this->flags()->active('core.beta', $user));
    }

    public function test_a_flag_switched_on_for_one_user_stays_off_for_the_platform(): void
    {
        $this->manager()->set('core.alpha', FeatureScope::user('5'), true, $this->origin);

        $this->assertTrue($this->flags()->active('core.alpha', new FeatureContext(null, '5')));
        $this->assertFalse($this->flags()->active('core.alpha', new FeatureContext(null, '6')));
        $this->assertFalse($this->flags()->active('core.alpha', FeatureContext::platform()));
    }

    public function test_the_current_context_comes_from_the_authenticated_user_and_the_tenant_context(): void
    {
        $this->app->instance(TenantContext::class, new FakeTenantContext(current: '7'));
        $this->manager()->set('core.alpha', FeatureScope::tenant('7'), true, $this->origin);
        $this->manager()->set('core.beta', FeatureScope::user('42'), true, $this->origin);

        $this->forgetResolvedFlags();
        $this->assertSame(['core.alpha'], $this->flags()->enabled());

        $this->actingAs($this->userWithId(42));
        $this->forgetResolvedFlags();

        $this->assertSame(['core.alpha', 'core.beta'], $this->flags()->enabled());
    }

    public function test_a_change_dispatches_one_event_with_the_actor_and_the_source(): void
    {
        Event::fake([FeatureFlagChanged::class]);

        $this->assertTrue($this->manager()->set('core.alpha', FeatureScope::tenant('3'), true, $this->origin));
        $this->assertFalse($this->manager()->set('core.alpha', FeatureScope::tenant('3'), true, $this->origin));
        $this->assertTrue($this->manager()->set('core.alpha', FeatureScope::tenant('3'), false, $this->origin));

        Event::assertDispatchedTimes(FeatureFlagChanged::class, 2);
        Event::assertDispatched(FeatureFlagChanged::class, fn (FeatureFlagChanged $event): bool => $event->flag === 'core.alpha'
            && $event->scope->type === FeatureScopeType::Tenant
            && $event->scope->id === '3'
            && $event->previous === null
            && $event->current === true
            && $event->origin->actor === 'owner'
            && $event->origin->source === 'console@test'
            && $event->origin->reason === 'rollout');
        Event::assertDispatched(FeatureFlagChanged::class, fn (FeatureFlagChanged $event): bool => $event->previous === true && $event->current === false);

        $row = DB::table('core_feature_flags')->first();
        $this->assertNotNull($row);
        $this->assertSame('owner', $row->changed_by);
        $this->assertSame('console@test', $row->changed_from);
    }

    public function test_a_change_is_written_to_the_log(): void
    {
        $log = Log::spy();

        $this->manager()->set('core.alpha', FeatureScope::user('9'), true, $this->origin);

        $log->shouldHaveReceived('notice')->once()->with('feature_flag.changed', Mockery::on(fn (array $context): bool => $context['flag'] === 'core.alpha'
            && $context['scope'] === 'user'
            && $context['scope_id'] === '9'
            && $context['previous'] === null
            && $context['current'] === true
            && $context['actor'] === 'owner'
            && $context['source'] === 'console@test'
            && $context['reason'] === 'rollout'
            && is_string($context['occurred_at'])));
    }

    public function test_forget_removes_only_the_given_scope(): void
    {
        $this->manager()->set('core.alpha', FeatureScope::platform(), true, $this->origin);
        $this->manager()->set('core.alpha', FeatureScope::tenant('4'), false, $this->origin);

        $this->assertFalse($this->flags()->active('core.alpha', new FeatureContext('4')));

        $this->assertTrue($this->manager()->forget('core.alpha', FeatureScope::tenant('4'), $this->origin));
        $this->assertFalse($this->manager()->forget('core.alpha', FeatureScope::tenant('4'), $this->origin));

        $this->assertTrue($this->flags()->active('core.alpha', new FeatureContext('4')));
    }

    public function test_purge_removes_every_scope_of_the_given_flags(): void
    {
        Event::fake([FeatureFlagChanged::class]);

        $this->manager()->set('core.alpha', FeatureScope::platform(), true, $this->origin);
        $this->manager()->set('core.alpha', FeatureScope::user('1'), true, $this->origin);
        $this->manager()->set('core.beta', FeatureScope::platform(), true, $this->origin);

        $this->assertSame(2, $this->manager()->purge(['core.alpha'], $this->origin));

        $this->assertFalse($this->flags()->active('core.alpha', new FeatureContext(null, '1')));
        $this->assertTrue($this->flags()->active('core.beta', FeatureContext::platform()));
        Event::assertDispatched(FeatureFlagChanged::class, fn (FeatureFlagChanged $event): bool => $event->flag === 'core.alpha' && $event->current === null);
    }

    public function test_invalid_scope_type_rows_in_the_database_are_ignored(): void
    {
        DB::table('core_feature_flags')->insert([
            'flag' => 'core.alpha',
            'scope_type' => 'unknown',
            'scope_id' => '1',
            'enabled' => true,
        ]);

        $context = new FeatureContext('1');
        $this->assertFalse($this->flags()->active('core.alpha', $context));
        $this->assertSame([], $this->flags()->enabled($context));
        $this->assertSame(0, $this->manager()->purge(['core.alpha'], $this->origin));
        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    private function flags(): FeatureFlags
    {
        return $this->app->make(FeatureFlags::class);
    }

    private function manager(): ManagesFeatureFlags
    {
        return $this->app->make(ManagesFeatureFlags::class);
    }

    private function forgetResolvedFlags(): void
    {
        $this->app->forgetScopedInstances();
    }

    private function userWithId(int $id): User
    {
        $user = User::factory()->make();
        $user->id = $id;

        return $user;
    }
}
