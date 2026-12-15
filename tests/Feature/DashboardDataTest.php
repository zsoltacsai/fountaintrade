<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Dashboard\DashboardLists;
use App\Dashboard\Granularity;
use App\Dashboard\SalesDashboard;
use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class DashboardDataTest extends TestCase
{
    private const array MODULES = ['reports', 'pos', 'inventory', 'purchasing'];

    use InteractsWithTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/Budapest'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_the_summary_buckets_sales_by_the_tenant_calendar_day_and_compares_with_the_same_time_before(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        $this->sale($tenantId, $locationId, '2026-12-14 23:30:00', 1000);
        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->sale($tenantId, $locationId, '2026-12-14 08:00:00', 600);
        $this->sale($tenantId, $locationId, '2026-12-14 12:00:00', 9000);
        $this->actAsTenant($tenantId);

        $payload = $this->actingAs($user)->getJson(route('dashboard.summary'))->assertOk()->json();

        $this->assertSame(1500, $payload['today']['gross']['amount']);
        $this->assertSame('HUF', $payload['today']['gross']['currency']);
        $this->assertSame(2, $payload['today']['count']);
        $this->assertEquals(150, $payload['today']['gross_change']);
        $this->assertSame('2026-12-15', $payload['sparkline'][6]['date']);
        $this->assertSame(1500, $payload['sparkline'][6]['gross']);
        $this->assertSame(9600, $payload['sparkline'][5]['gross']);
        $this->assertCount(7, $payload['sparkline']);
    }

    public function test_the_summary_leaves_the_change_empty_without_a_comparison_base(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->actAsTenant($tenantId);

        $payload = $this->actingAs($user)->getJson(route('dashboard.summary'))->assertOk()->json();

        $this->assertNull($payload['today']['gross_change']);
        $this->assertNull($payload['week']['gross_change']);
        $this->assertSame(500, $payload['week']['gross']['amount']);
    }

    public function test_sales_of_other_tenants_are_not_counted(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        [$otherTenantId] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);
        $otherLocationId = $this->location($otherTenantId);

        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->sale($otherTenantId, $otherLocationId, '2026-12-15 07:00:00', 7000);
        $this->actAsTenant($tenantId);

        $payload = $this->actingAs($user)->getJson(route('dashboard.summary'))->assertOk()->json();

        $this->assertSame(500, $payload['today']['gross']['amount']);
        $this->assertSame(1, $payload['today']['count']);

        $series = $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'month']))->assertOk()->json();

        $this->assertSame(500, array_sum(array_column($series['current'], 'gross')));
    }

    public function test_the_series_returns_a_current_and_a_previous_window_for_each_granularity(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->sale($tenantId, $locationId, '2026-12-01 07:00:00', 300);
        $this->sale($tenantId, $locationId, '2026-11-20 07:00:00', 200);
        $this->actAsTenant($tenantId);

        $day = $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'day']))->assertOk()->json();
        $week = $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'week']))->assertOk()->json();
        $month = $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'month']))->assertOk()->json();

        $this->assertCount(14, $day['current']);
        $this->assertSame('2026-12-15', $day['current'][13]['start']);
        $this->assertSame(500, $day['current'][13]['gross']);
        $this->assertSame(1, $day['current'][13]['count']);
        $this->assertCount(14, $day['previous']);
        $this->assertSame('2026-12-01', $day['previous'][13]['start']);
        $this->assertSame(300, $day['previous'][13]['gross']);

        $this->assertCount(12, $week['current']);
        $this->assertSame('2026-12-14', $week['current'][11]['start']);
        $this->assertSame(500, $week['current'][11]['gross']);

        $this->assertCount(12, $month['current']);
        $this->assertSame('2026-12-01', $month['current'][11]['start']);
        $this->assertSame(800, $month['current'][11]['gross']);
        $this->assertSame('2026-11-01', $month['current'][10]['start']);
        $this->assertSame(200, $month['current'][10]['gross']);
        $this->assertSame(0, $month['currency']['fraction_digits']);
    }

    public function test_the_series_rejects_an_unknown_granularity(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'decade']))->assertStatus(422);
    }

    public function test_the_low_stock_card_lists_the_most_urgent_items_first_and_counts_all(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        foreach (range(1, 7) as $number) {
            $productId = $this->product($tenantId, 'SKU-'.$number, 'Product '.$number);
            $this->threshold($tenantId, $locationId, $productId, '10.000');
            $this->stockLevel($tenantId, $locationId, $productId, (string) $number.'.000');
        }

        $this->actAsTenant($tenantId);

        $payload = $this->actingAs($user)->getJson(route('dashboard.low-stock'))->assertOk()->json();

        $this->assertSame(7, $payload['total']);
        $this->assertCount(5, $payload['items']);
        $this->assertSame('Product 1', $payload['items'][0]['name']);
        $this->assertSame('1.000', $payload['items'][0]['quantity']);
        $this->assertSame('Main shop', $payload['items'][0]['location']);
    }

    public function test_recent_sales_are_limited_to_five_and_newest_first(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        foreach (range(1, 7) as $hour) {
            $this->sale($tenantId, $locationId, sprintf('2026-12-15 %02d:00:00', $hour), $hour * 100);
        }

        $this->actAsTenant($tenantId);

        $payload = $this->actingAs($user)->getJson(route('dashboard.recent-sales'))->assertOk()->json();

        $this->assertCount(5, $payload['items']);
        $this->assertSame(700, $payload['items'][0]['gross']['amount']);
        $this->assertSame('Item', $payload['items'][0]['first_line']);
        $this->assertSame('cash', $payload['items'][0]['payment_method']);
        $this->assertStringEndsWith('+01:00', $payload['items'][0]['completed_at']);
    }

    public function test_open_purchasing_counts_placed_orders_when_the_feature_is_on(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);
        $this->enableFeature('purchasing.orders');

        foreach (['draft', 'ordered', 'partially_received', 'received'] as $number => $status) {
            DB::table('purchasing_orders')->insert([
                'tenant_id' => $tenantId,
                'number' => $number + 1,
                'status' => $status,
                'supplier_name' => 'Supplier Co.',
                'location_id' => $locationId,
                'currency_code' => 'HUF',
                'net_total' => 100,
                'vat_total' => 27,
                'gross_total' => 127,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actAsTenant($tenantId);

        $this->actingAs($user)->getJson(route('dashboard.open-purchasing'))->assertOk()->assertJson(['count' => 2]);
    }

    public function test_the_open_purchasing_card_is_off_without_the_feature(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->getJson(route('dashboard.open-purchasing'))->assertForbidden();
    }

    public function test_a_cashier_sees_only_the_recent_sales_list(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->getJson(route('dashboard.summary'))->assertForbidden();
        $this->actingAs($user)->getJson(route('dashboard.series'))->assertForbidden();
        $this->actingAs($user)->getJson(route('dashboard.open-purchasing'))->assertForbidden();
        $this->actingAs($user)->getJson(route('dashboard.recent-sales'))->assertOk();
        $this->actingAs($user)->getJson(route('dashboard.low-stock'))->assertForbidden();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Dashboard')
                ->where('widgets.revenue', false)
                ->where('widgets.open_purchasing', false)
                ->where('widgets.recent_sales', true)
                ->where('widgets.low_stock', false)
                ->where('timezone', 'Europe/Budapest'),
            );
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function modulesBehindTheWidgets(): array
    {
        return [
            'reports module' => ['reports', ['dashboard.summary', 'dashboard.series']],
            'pos module' => ['pos', ['dashboard.summary', 'dashboard.series', 'dashboard.recent-sales']],
            'inventory module' => ['inventory', ['dashboard.low-stock']],
            'purchasing module' => ['purchasing', ['dashboard.open-purchasing']],
        ];
    }

    /**
     * @param  list<string>  $routes
     */
    #[DataProvider('modulesBehindTheWidgets')]
    public function test_a_workspace_without_the_module_gets_no_widget_and_no_data(string $missing, array $routes): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Owner, array_values(array_diff(self::MODULES, [$missing])));
        $locationId = $this->location($tenantId);
        $this->enableFeature('purchasing.orders');
        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->actAsTenant($tenantId);

        foreach ($routes as $route) {
            $this->actingAs($user)->getJson(route($route))->assertForbidden();
        }

        $hidden = ['reports' => 'revenue', 'pos' => 'recent_sales', 'inventory' => 'low_stock', 'purchasing' => 'open_purchasing'][$missing];

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('widgets.'.$hidden, false));
    }

    public function test_the_data_services_refuse_a_workspace_without_the_module_even_when_called_directly(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Owner, []);
        $this->enableFeature('purchasing.orders');
        $this->actAsTenant($tenantId);
        $this->actingAs($user);

        $calls = [
            fn () => $this->app->make(SalesDashboard::class)->summary('HUF'),
            fn () => $this->app->make(SalesDashboard::class)->series(Granularity::Day, 'HUF'),
            fn () => $this->app->make(DashboardLists::class)->lowStock(),
            fn () => $this->app->make(DashboardLists::class)->recentSales('HUF'),
            fn () => $this->app->make(DashboardLists::class)->openPurchasing(),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('The data service answered without the module entitlement.');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_sales_in_other_currencies_are_left_out_of_the_amounts_and_reported(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        $this->sale($tenantId, $locationId, '2026-12-15 07:00:00', 500);
        $this->sale($tenantId, $locationId, '2026-12-15 08:00:00', 90000, 'EUR');
        $this->sale($tenantId, $locationId, '2026-12-14 08:00:00', 100, 'HUF');
        $this->actAsTenant($tenantId);

        $summary = $this->actingAs($user)->getJson(route('dashboard.summary'))->assertOk()->json();

        $this->assertSame(500, $summary['today']['gross']['amount']);
        $this->assertSame('HUF', $summary['today']['gross']['currency']);
        $this->assertSame(2, $summary['today']['count']);
        $this->assertSame(600, $summary['week']['gross']['amount']);
        $this->assertSame(['EUR'], $summary['other_currencies']);

        $series = $this->actingAs($user)->getJson(route('dashboard.series'))->assertOk()->json();

        $this->assertSame(500, $series['current'][13]['gross']);
        $this->assertSame(2, $series['current'][13]['count']);
        $this->assertSame(['EUR'], $series['other_currencies']);
    }

    public function test_a_workspace_with_one_currency_reports_no_other_currencies(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $this->sale($tenantId, $this->location($tenantId), '2026-12-15 07:00:00', 500);
        $this->actAsTenant($tenantId);

        $this->assertSame([], $this->actingAs($user)->getJson(route('dashboard.summary'))->json('other_currencies'));
    }

    public function test_the_sales_figures_come_from_one_grouped_query_not_from_every_sale(): void
    {
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        foreach (range(1, 20) as $minute) {
            $this->sale($tenantId, $locationId, sprintf('2026-12-15 07:%02d:00', $minute), 100);
        }

        $this->actAsTenant($tenantId);
        $this->actingAs($user);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->app->make(SalesDashboard::class)->series(Granularity::Month, 'HUF');
        $this->app->make(SalesDashboard::class)->summary('HUF');

        $saleQueries = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'pos_sales'));
        DB::disableQueryLog();

        $this->assertCount(2, $saleQueries);

        foreach ($saleQueries as $query) {
            $this->assertStringContainsString('group by', strtolower($query['query']));
        }
    }

    public function test_the_buckets_follow_the_tenant_calendar_across_the_autumn_clock_change(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-26 10:00:00', 'Europe/Budapest'));
        [$tenantId, $user] = $this->entitledMember(SystemRole::Manager);
        $locationId = $this->location($tenantId);

        $this->sale($tenantId, $locationId, '2026-10-24 22:30:00', 100);
        $this->sale($tenantId, $locationId, '2026-10-25 22:30:00', 200);
        $this->sale($tenantId, $locationId, '2026-10-25 23:30:00', 400);
        $this->actAsTenant($tenantId);

        $series = $this->actingAs($user)->getJson(route('dashboard.series', ['granularity' => 'day']))->assertOk()->json();

        $this->assertSame('2026-10-26', $series['current'][13]['start']);
        $this->assertSame(400, $series['current'][13]['gross']);
        $this->assertSame('2026-10-25', $series['current'][12]['start']);
        $this->assertSame(300, $series['current'][12]['gross']);
        $this->assertSame(0, $series['current'][11]['gross']);
    }

    public function test_the_data_endpoints_need_a_signed_in_member_of_a_workspace(): void
    {
        $this->getJson(route('dashboard.summary'))->assertUnauthorized();

        $this->actingAs(User::factory()->create())->get(route('dashboard.summary'))->assertRedirect(route('core.tenants.index'));
    }

    /**
     * @param  list<string>  $modules
     * @return array{0: int, 1: User}
     */
    private function entitledMember(SystemRole $role = SystemRole::Owner, array $modules = self::MODULES): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);

        foreach ($modules as $module) {
            $this->app->make(Entitlements::class)->enableModuleForTenant($tenantId, $module);
        }

        return [$tenantId, $user];
    }

    private function location(int $tenantId): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(4)),
            'name' => 'Main shop',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function product(int $tenantId, string $sku, string $name): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => $name,
            'type' => 'finished_good',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function threshold(int $tenantId, int $locationId, int $productId, string $minimum): void
    {
        DB::table('inventory_stock_thresholds')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'product_id' => $productId,
            'min_quantity' => $minimum,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function stockLevel(int $tenantId, int $locationId, int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function sale(int $tenantId, int $locationId, string $completedAtUtc, int $gross, string $currency = 'HUF'): void
    {
        $saleId = (int) DB::table('pos_sales')->insertGetId([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'customer_id' => null,
            'currency_code' => $currency,
            'payment_method' => 'cash',
            'net_total' => $gross,
            'vat_total' => 0,
            'gross_total' => $gross,
            'paid_total' => $gross,
            'change_total' => 0,
            'note' => null,
            'actor_id' => null,
            'completed_at' => $completedAtUtc,
            'created_at' => $completedAtUtc,
            'updated_at' => $completedAtUtc,
        ]);

        DB::table('pos_sale_lines')->insert([
            'tenant_id' => $tenantId,
            'sale_id' => $saleId,
            'product_id' => null,
            'description' => 'Item',
            'quantity' => '1.000',
            'unit_price_net' => $gross,
            'vat_rate_basis_points' => 0,
            'net_total' => $gross,
            'vat_total' => 0,
            'gross_total' => $gross,
            'created_at' => $completedAtUtc,
            'updated_at' => $completedAtUtc,
        ]);
    }
}
