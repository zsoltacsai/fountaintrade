<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FeatureChangeGuardTest extends TestCase
{
    use RefreshDatabase;

    private FeatureChangeOrigin $origin;

    private ToggleableGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = new FeatureChangeOrigin('owner', 'console@test');
        $this->defineFeature('core.alpha');
        $this->defineFeature('core.beta');
        $this->guard = new ToggleableGuard;
        $this->app->instance(ToggleableGuard::class, $this->guard);
        $this->app->tag([ToggleableGuard::class], FeatureChangeGuard::TAG);
    }

    public function test_a_guard_can_refuse_turning_a_flag_off_and_the_flag_stays_on(): void
    {
        $this->flags()->set('core.alpha', FeatureScope::tenant('1'), true, $this->origin);
        $this->guard->refuse = true;

        $this->expectException(FeatureChangeRefused::class);

        try {
            $this->flags()->set('core.alpha', FeatureScope::tenant('1'), false, $this->origin);
        } finally {
            $this->assertTrue($this->app->make(FeatureFlags::class)->active('core.alpha', new FeatureContext('1')));
        }
    }

    public function test_a_refused_forget_and_purge_keep_the_stored_value(): void
    {
        $this->flags()->set('core.alpha', FeatureScope::tenant('1'), true, $this->origin);
        $this->guard->refuse = true;

        foreach ([
            fn () => $this->flags()->forget('core.alpha', FeatureScope::tenant('1'), $this->origin),
            fn () => $this->flags()->purge(['core.alpha'], $this->origin),
        ] as $change) {
            try {
                $change();
                $this->fail('The guard must refuse the change.');
            } catch (FeatureChangeRefused) {
                $this->assertTrue($this->app->make(FeatureFlags::class)->active('core.alpha', new FeatureContext('1')));
            }
        }
    }

    public function test_turning_a_flag_on_or_switching_an_already_off_flag_is_never_refused(): void
    {
        $this->guard->refuse = true;

        $this->assertTrue($this->flags()->set('core.alpha', FeatureScope::tenant('1'), true, $this->origin));
        $this->assertTrue($this->flags()->set('core.beta', FeatureScope::tenant('1'), false, $this->origin));
        $this->assertFalse($this->flags()->set('core.beta', FeatureScope::tenant('1'), false, $this->origin));
        $this->assertTrue($this->flags()->forget('core.beta', FeatureScope::tenant('1'), $this->origin));
        $this->assertFalse($this->flags()->forget('core.beta', FeatureScope::tenant('1'), $this->origin));
        $this->assertSame(0, $this->flags()->purge(['core.beta'], $this->origin));
    }

    public function test_the_guard_is_consulted_with_the_flag_and_the_scope_when_it_allows_the_change(): void
    {
        $this->flags()->set('core.alpha', FeatureScope::tenant('1'), true, $this->origin);

        $this->assertTrue($this->flags()->set('core.alpha', FeatureScope::tenant('1'), false, $this->origin));
        $this->assertSame([['core.alpha', 'tenant:1']], $this->guard->seen);
    }

    private function flags(): ManagesFeatureFlags
    {
        return $this->app->make(ManagesFeatureFlags::class);
    }
}

final class ToggleableGuard implements FeatureChangeGuard
{
    public bool $refuse = false;

    /** @var list<array{string, string}> */
    public array $seen = [];

    public function assertMayDisable(string $flag, FeatureScope $scope): void
    {
        $this->seen[] = [$flag, $scope->key()];

        if ($this->refuse) {
            throw FeatureChangeRefused::because($flag, 'test');
        }
    }
}
