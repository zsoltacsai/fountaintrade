<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use App\Modules\ModuleFeature;
use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Features\CurrentFeatureContext;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Features\FeatureFlagService;
use FountainTrade\Core\Features\FeatureValueRepository;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

final class FeatureFlagCacheTest extends TestCase
{
    use RefreshDatabase;

    private CacheRepository $sharedRedis;

    private int $flagQueries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['core.alpha', 'core.beta', 'core.gamma', 'core.delta'] as $flag) {
            $this->defineFeature($flag);
        }

        $this->sharedRedis = Cache::store('array');
        $this->sharedRedis->flush();

        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, FeatureValueRepository::TABLE)) {
                $this->flagQueries++;
            }
        });
    }

    public function test_a_request_needs_one_query_on_a_cold_cache_and_none_on_a_warm_cache(): void
    {
        $writer = $this->color();
        $writer->set('core.alpha', FeatureScope::platform(), true, $this->origin());
        $writer->set('core.beta', FeatureScope::tenant('1'), true, $this->origin());
        $writer->set('core.gamma', FeatureScope::user('2'), true, $this->origin());
        $this->sharedRedis->flush();
        $this->flagQueries = 0;

        $context = new FeatureContext('1', '2');
        $request = $this->color();

        foreach (['core.alpha', 'core.beta', 'core.gamma', 'core.delta', 'core.alpha'] as $flag) {
            $request->active($flag, $context);
        }

        $this->assertSame(['core.alpha', 'core.beta', 'core.gamma'], $request->enabled($context));
        $this->assertSame(1, $this->flagQueries, 'cold cache: one query for the platform, tenant and user scopes together');

        $this->flagQueries = 0;
        $nextRequest = $this->color();

        $this->assertTrue($nextRequest->active('core.gamma', $context));
        $this->assertSame(['core.alpha', 'core.beta', 'core.gamma'], $nextRequest->enabled($context));
        $this->assertSame(0, $this->flagQueries, 'warm cache: no query');
    }

    public function test_a_change_made_by_one_color_is_seen_by_the_other_color_on_its_next_request(): void
    {
        $context = new FeatureContext('1', '2');

        $blue = $this->color();
        $this->assertFalse($blue->active('core.alpha', $context));

        $green = $this->color();
        $green->set('core.alpha', FeatureScope::tenant('1'), true, $this->origin());

        $this->assertTrue($this->color()->active('core.alpha', $context));

        $this->color()->set('core.alpha', FeatureScope::user('2'), false, $this->origin());
        $this->assertFalse($this->color()->active('core.alpha', $context));
        $this->assertTrue($this->color()->active('core.alpha', new FeatureContext('1', '3')));

        $this->color()->purge(['core.alpha'], $this->origin());
        $this->assertFalse($this->color()->active('core.alpha', new FeatureContext('1', '3')));
    }

    public function test_an_older_image_ignores_flags_it_does_not_define(): void
    {
        $this->color()->set('core.delta', FeatureScope::platform(), true, $this->origin());

        $catalog = new FeatureCatalog($this->app->make(ModuleManager::class));
        $catalog->define(new ModuleFeature('core.alpha', 'core', 'Test feature'));
        $older = $this->color($catalog);

        $this->assertSame([], $older->enabled(FeatureContext::platform()));
        $this->assertTrue($this->color()->active('core.delta', FeatureContext::platform()));
    }

    private function color(?FeatureCatalog $catalog = null): FeatureFlagService
    {
        return new FeatureFlagService(
            catalog: $catalog ?? $this->app->make(FeatureCatalog::class),
            values: new FeatureValueRepository(DB::connection(), $this->sharedRedis, 300, 'core:features:'),
            currentContext: $this->app->make(CurrentFeatureContext::class),
            database: DB::connection(),
            events: $this->app->make(Dispatcher::class),
            logger: $this->app->make(LoggerInterface::class),
        );
    }

    private function origin(): FeatureChangeOrigin
    {
        return new FeatureChangeOrigin('owner', 'console@test');
    }
}
