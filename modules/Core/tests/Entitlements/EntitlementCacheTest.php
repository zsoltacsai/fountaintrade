<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Entitlements\EntitlementCache;
use FountainTrade\Core\Entitlements\EntitlementService;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EntitlementCacheTest extends TestCase
{
    use RefreshDatabase;

    private CacheRepository $sharedRedis;

    private int $entitlementQueries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sharedRedis = Cache::store('array');
        $this->sharedRedis->flush();

        DB::listen(function (QueryExecuted $query): void {
            foreach ([
                EntitlementCache::PLANS_TABLE,
                EntitlementCache::ADDONS_TABLE,
                EntitlementCache::TENANT_ENTITLEMENTS_TABLE,
                EntitlementCache::TENANT_MODULES_TABLE,
            ] as $table) {
                if (str_contains($query->sql, $table)) {
                    $this->entitlementQueries++;

                    break;
                }
            }
        });
    }

    public function test_warm_cache_needs_zero_queries_and_stores_plain_arrays(): void
    {
        $context = $this->app->make(ManagesTenantContext::class);
        $tenant = Tenant::create(['name' => 'Cached Store']);

        $writer = $this->color();
        $writer->assignPlanForTenant($tenant->id, PlanSlug::Start);
        $this->sharedRedis->flush();
        $this->entitlementQueries = 0;

        $context->runAs($tenant->id, function (): void {
            $request = $this->color();
            $this->assertTrue($request->hasModule('pos'));
            $this->assertFalse($request->hasModule('loyalty'));
            $this->assertSame(1, $request->limit('locations'));
            $this->assertGreaterThan(0, $this->entitlementQueries);

            $this->entitlementQueries = 0;
            $nextRequest = $this->color();
            $this->assertTrue($nextRequest->hasModule('pos'));
            $this->assertFalse($nextRequest->hasModule('loyalty'));
            $this->assertSame(1, $nextRequest->limit('locations'));
            $this->assertSame(0, $this->entitlementQueries);
        });

        $cache = new EntitlementCache(DB::connection(), $this->sharedRedis, 300, 'core:entitlements:');
        $this->assertIsArray($this->sharedRedis->get($cache->catalogKey()));
        $this->assertIsArray($this->sharedRedis->get($cache->tenantKey((string) $tenant->id)));
    }

    public function test_a_change_made_by_one_color_is_seen_by_the_other_color_on_its_next_request(): void
    {
        $context = $this->app->make(ManagesTenantContext::class);
        $tenant = Tenant::create(['name' => 'Blue Green Store']);

        $blue = $this->color();
        $blue->assignPlanForTenant($tenant->id, PlanSlug::Start);

        $context->runAs($tenant->id, function (): void {
            $this->assertFalse($this->color()->hasModule('loyalty'));
            $this->assertSame(1, $this->color()->limit('locations'));
        });

        $green = $this->color();
        $green->enableModuleForTenant($tenant->id, 'loyalty');
        $green->setLimitOverrideForTenant($tenant->id, 'locations', 7);

        $context->runAs($tenant->id, function (): void {
            $blueNext = $this->color();
            $this->assertTrue($blueNext->hasModule('loyalty'));
            $this->assertSame(7, $blueNext->limit('locations'));
        });

        $green->assignPlanForTenant($tenant->id, PlanSlug::Business);

        $context->runAs($tenant->id, function (): void {
            $this->assertTrue($this->color()->hasModule('purchasing'));
        });
    }

    private function color(): EntitlementService
    {
        $context = $this->app->make(ManagesTenantContext::class);

        return new EntitlementService(
            tenantContext: $context,
            tenantContextManager: $context,
            cache: new EntitlementCache(DB::connection(), $this->sharedRedis, 300, 'core:entitlements:'),
            database: DB::connection(),
        );
    }
}
