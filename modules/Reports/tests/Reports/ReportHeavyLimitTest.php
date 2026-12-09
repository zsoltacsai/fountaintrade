<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReportHeavyLimitTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['heavy-requests.store' => 'array', 'heavy-requests.per_tenant' => 1, 'heavy-requests.global' => 6]);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function heavyRoutes(): iterable
    {
        yield 'page' => ['reports.index', []];
        yield 'sales export' => ['reports.export', ['report' => 'sales']];
        yield 'purchases export' => ['reports.export', ['report' => 'purchases']];
        yield 'stock export' => ['reports.export', ['report' => 'stock']];
    }

    /**
     * @param  array<string, string>  $parameters
     */
    #[DataProvider('heavyRoutes')]
    public function test_a_second_concurrent_heavy_report_request_of_the_same_tenant_is_refused(string $route, array $parameters): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->assertTrue($this->lockSlot('heavy-requests:tenant:'.$tenantId.':0', 60));

        $this->actingAs($manager)
            ->getJson(route($route, $parameters))
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('scope', 'tenant');
    }

    public function test_another_tenant_is_not_blocked_by_a_busy_tenant(): void
    {
        [$busyTenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->assertTrue($this->lockSlot('heavy-requests:tenant:'.$busyTenantId.':0', 60));
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('reports.index'))->assertOk();
    }

    public function test_the_slot_is_free_again_after_a_report_and_the_help_page_is_never_limited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('reports.index'))->assertOk();
        $this->actingAs($manager)->getJson(route('reports.index'))->assertOk();

        $this->assertTrue($this->lockSlot('heavy-requests:tenant:'.$tenantId.':0', 5));
        $this->actingAs($manager)->get(route('reports.help'))->assertOk();
    }

    private function lockSlot(string $name, int $seconds): bool
    {
        $store = Cache::store('array')->getStore();

        $this->assertInstanceOf(LockProvider::class, $store);

        return $store->lock($name, $seconds)->get();
    }
}
