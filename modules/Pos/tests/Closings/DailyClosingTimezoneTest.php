<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Closings\DailyClosingService;
use FountainTrade\Pos\Contracts\InvalidDailyClosing;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DailyClosingTimezoneTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2030-01-01 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_hungarian_closing_day_runs_from_local_midnight_to_local_midnight(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-09 22:59:59');
        $this->createSale($tenantId, $locationId, '2026-12-09 23:00:00');
        $this->createSale($tenantId, $locationId, '2026-12-10 22:59:59');
        $this->createSale($tenantId, $locationId, '2026-12-10 23:00:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.closing_date', '2026-12-10')
            ->assertJsonPath('closing.sales_count', 2)
            ->assertJsonPath('closing.window.timezone', 'Europe/Budapest')
            ->assertJsonPath('closing.window.legacy_utc_boundary', false);

        $this->assertInstant('2026-12-09 23:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2026-12-10 23:00:00', $response->json('closing.window.ends_at'));

        $stored = DailyClosing::query()->firstOrFail();
        $this->assertSame('Europe/Budapest', $stored->timezone);
        $this->assertSame('2026-12-09 23:00:00', DB::table('pos_daily_closings')->where('id', $stored->id)->value('window_starts_at'));
        $this->assertSame('2026-12-10 23:00:00', DB::table('pos_daily_closings')->where('id', $stored->id)->value('window_ends_at'));
    }

    public function test_a_sale_just_after_local_midnight_belongs_to_the_new_local_day_not_the_utc_day(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-09 23:30:00');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-09'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 0);

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);
    }

    public function test_a_hungarian_summer_midnight_uses_the_summer_offset(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-07-14 21:59:59');
        $this->createSale($tenantId, $locationId, '2026-07-14 22:00:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-07-15'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);

        $this->assertInstant('2026-07-14 22:00:00', $response->json('closing.window.starts_at'));
    }

    public function test_the_autumn_dst_day_is_twenty_five_hours_long(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-10-24 21:59:59');
        $this->createSale($tenantId, $locationId, '2026-10-24 22:00:00');
        $this->createSale($tenantId, $locationId, '2026-10-25 01:30:00');
        $this->createSale($tenantId, $locationId, '2026-10-25 22:59:59');
        $this->createSale($tenantId, $locationId, '2026-10-25 23:00:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-10-25'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 3);

        $this->assertInstant('2026-10-24 22:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2026-10-25 23:00:00', $response->json('closing.window.ends_at'));
        $this->assertSame(25 * 3600, $this->windowSeconds($response->json('closing.window')));
    }

    public function test_the_spring_dst_day_is_twenty_three_hours_long(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2027-03-27 22:59:59');
        $this->createSale($tenantId, $locationId, '2027-03-27 23:00:00');
        $this->createSale($tenantId, $locationId, '2027-03-28 21:59:59');
        $this->createSale($tenantId, $locationId, '2027-03-28 22:00:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2027-03-28'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 2);

        $this->assertInstant('2027-03-27 23:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2027-03-28 22:00:00', $response->json('closing.window.ends_at'));
        $this->assertSame(23 * 3600, $this->windowSeconds($response->json('closing.window')));
    }

    public function test_romanian_tenant_uses_bucharest_time_and_tenants_stay_isolated(): void
    {
        [$huTenant, $huManager] = $this->tenantWithMember(SystemRole::Manager);
        [$roTenant, $roManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($huTenant, 'Europe/Budapest');
        $this->setTimezone($roTenant, 'Europe/Bucharest');
        $huLocation = $this->createLocation($huTenant);
        $roLocation = $this->createLocation($roTenant);

        $this->createSale($huTenant, $huLocation, '2026-10-24 21:30:00');
        $this->createSale($huTenant, $huLocation, '2026-10-24 22:30:00');
        $this->createSale($roTenant, $roLocation, '2026-10-24 21:30:00');

        $this->actAsTenant($huTenant);
        $hu = $this->actingAs($huManager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-10-25'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);

        $this->actAsTenant($roTenant);
        $ro = $this->actingAs($roManager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-10-25'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1)
            ->assertJsonPath('closing.window.timezone', 'Europe/Bucharest');

        $this->assertInstant('2026-10-24 22:00:00', $hu->json('closing.window.starts_at'));
        $this->assertInstant('2026-10-24 21:00:00', $ro->json('closing.window.starts_at'));
        $this->assertInstant('2026-10-25 22:00:00', $ro->json('closing.window.ends_at'));
        $this->assertSame(25 * 3600, $this->windowSeconds($ro->json('closing.window')));
        $this->assertSame(2, DailyClosing::withoutTenantScope()->count());
    }

    public function test_returns_and_cash_movements_follow_the_same_local_window(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Front Desk', 'HUF', $manager->id);
        $session = $cash->open($register->id, '10000', $manager->id);
        DB::table('cash_sessions')->where('id', $session->id)->update(['opened_at' => '2026-12-09 08:00:00']);

        $outside = $this->cashSale($manager, $locationId);
        $inside = $this->cashSale($manager, $locationId);

        $outsideMovement = (int) DB::table('cash_movements')->where('session_id', $session->id)->orderBy('id')->value('id');
        $insideMovement = (int) DB::table('cash_movements')->where('session_id', $session->id)->orderByDesc('id')->value('id');

        DB::table('pos_sales')->where('id', $outside)->update(['completed_at' => '2026-12-09 22:30:00']);
        DB::table('pos_sales')->where('id', $inside)->update(['completed_at' => '2026-12-09 23:30:00']);
        DB::table('cash_movements')->where('id', $outsideMovement)->update(['occurred_at' => '2026-12-09 22:30:00']);
        DB::table('cash_movements')->where('id', $insideMovement)->update(['occurred_at' => '2026-12-09 23:30:00']);

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $inside]), [
                'refund_method' => 'cash',
                'lines' => [['sale_line_id' => (int) DB::table('pos_sale_lines')->where('sale_id', $inside)->value('id'), 'quantity' => '1']],
            ])
            ->assertCreated();
        DB::table('pos_returns')->where('sale_id', $inside)->update(['returned_at' => '2026-12-10 22:59:59']);

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $outside]), [
                'refund_method' => 'cash',
                'lines' => [['sale_line_id' => (int) DB::table('pos_sale_lines')->where('sale_id', $outside)->value('id'), 'quantity' => '1']],
            ])
            ->assertCreated();
        DB::table('pos_returns')->where('sale_id', $outside)->update(['returned_at' => '2026-12-10 23:00:00']);

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1)
            ->assertJsonPath('closing.returns_count', 1)
            ->assertJsonPath('closing.cash_summary.cash_sales_total', 1270)
            ->assertJsonPath('closing.cash_summary.session_count', 1);
    }

    public function test_closing_is_repeatable_and_a_closed_day_keeps_its_stored_boundary_after_a_timezone_change(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-09 23:30:00');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->assertSame(1, DailyClosing::query()->count());

        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['timezone' => 'Asia/Tokyo']);

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('preview.sales_count', 1)
            ->assertJsonPath('preview.window.timezone', 'Europe/Budapest');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertUnprocessable();
        $this->assertSame(1, DailyClosing::query()->count());
    }

    public function test_preview_matches_the_saved_closing_and_the_sale_directory_day_used_by_the_daily_report(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-09 22:59:59');
        $this->createSale($tenantId, $locationId, '2026-12-09 23:00:00');
        $this->createSale($tenantId, $locationId, '2026-12-10 12:00:00');
        $this->createSale($tenantId, $locationId, '2026-12-10 23:00:00');

        $preview = $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('preview.sales_count', 2);

        $closing = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated();

        $this->assertSame($preview->json('preview.sales_gross_total'), $closing->json('closing.sales_gross_total'));
        $this->assertSame($preview->json('preview.window.starts_at'), $closing->json('closing.window.starts_at'));

        $day = CarbonImmutable::createFromFormat('!Y-m-d', '2026-12-10', 'Europe/Budapest');
        $reportSales = $this->app->make(SaleDirectory::class)->between($day, $day);

        $this->assertCount($closing->json('closing.sales_count'), $reportSales);
    }

    public function test_default_closing_date_and_today_follow_the_tenant_timezone(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 23:30:00', 'UTC'));

        [$huTenant, $huManager] = $this->tenantWithMember(SystemRole::Manager);
        [$laTenant, $laManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($huTenant, 'Europe/Budapest');
        $this->setTimezone($laTenant, 'America/Los_Angeles');

        $this->actAsTenant($huTenant);
        $this->actingAs($huManager)
            ->getJson(route('pos.closings.index'))
            ->assertOk()
            ->assertJsonPath('filters.from', '2026-12-10');
        $this->actingAs($huManager)
            ->postJson(route('pos.closings.store'), [])
            ->assertCreated()
            ->assertJsonPath('closing.closing_date', '2026-12-09');

        $this->actAsTenant($laTenant);
        $this->actingAs($laManager)
            ->postJson(route('pos.closings.store'), [])
            ->assertCreated()
            ->assertJsonPath('closing.closing_date', '2026-12-08')
            ->assertJsonPath('closing.window.timezone', 'America/Los_Angeles');
    }

    public function test_service_resolves_the_window_from_the_tenant_context_without_a_request(): void
    {
        [$huTenant] = $this->tenantWithMember(SystemRole::Manager);
        [$roTenant] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($huTenant, 'Europe/Budapest');
        $this->setTimezone($roTenant, 'Europe/Bucharest');
        $this->createSale($huTenant, $this->createLocation($huTenant), '2026-12-09 22:30:00');
        $this->createSale($roTenant, $this->createLocation($roTenant), '2026-12-09 22:30:00');

        $context = $this->app->make(ManagesTenantContext::class);
        $service = $this->app->make(DailyClosingService::class);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', '2026-12-10', 'UTC');

        $context->set((string) $huTenant);
        $hu = $service->preview($day, $day);

        $context->set((string) $roTenant);
        $ro = $service->preview($day, $day);

        $context->clear();

        $this->assertSame(0, $hu->salesCount);
        $this->assertSame('Europe/Budapest', $hu->timezone);
        $this->assertSame(1, $ro->salesCount);
        $this->assertSame('Europe/Bucharest', $ro->timezone);

        $this->expectException(InvalidDailyClosing::class);
        $service->close($day, null, null, null);
    }

    public function test_the_first_closing_after_the_switch_starts_where_the_legacy_utc_closing_ended(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->legacyClosing($tenantId, '2026-12-09');

        $this->createSale($tenantId, $locationId, '2026-12-09 23:30:00');
        $this->createSale($tenantId, $locationId, '2026-12-10 00:00:00');
        $this->createSale($tenantId, $locationId, '2026-12-10 22:59:59');
        $this->createSale($tenantId, $locationId, '2026-12-10 23:00:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 2)
            ->assertJsonPath('closing.window.legacy_utc_boundary', false);

        $this->assertInstant('2026-12-10 00:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2026-12-10 23:00:00', $response->json('closing.window.ends_at'));

        $legacyId = (int) DailyClosing::query()->whereDate('closing_date', '2026-12-09')->value('id');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.show', ['closing' => $legacyId]))
            ->assertOk()
            ->assertJsonPath('closing.window.legacy_utc_boundary', true)
            ->assertJsonPath('closing.window.timezone', 'UTC');
    }

    public function test_a_back_dated_closing_before_the_last_legacy_one_keeps_the_utc_boundary(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->legacyClosing($tenantId, '2026-12-09');
        $this->createSale($tenantId, $locationId, '2026-12-08 23:30:00');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-08'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1)
            ->assertJsonPath('closing.window.timezone', 'UTC');

        $this->assertInstant('2026-12-08 00:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2026-12-09 00:00:00', $response->json('closing.window.ends_at'));
    }

    public function test_a_legacy_closing_of_another_scope_does_not_change_the_boundary(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->legacyClosing($tenantId, '2026-12-09', 'all');

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-09', 'location_id' => $locationId])
            ->assertCreated()
            ->assertJsonPath('closing.window.timezone', 'Europe/Budapest');

        $this->assertInstant('2026-12-08 23:00:00', $response->json('closing.window.starts_at'));
    }

    public function test_a_timezone_change_never_double_counts_the_overlapping_hour(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-10 22:30:00');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);

        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['timezone' => 'Europe/Bucharest']);

        $response = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-11'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 0)
            ->assertJsonPath('closing.window.timezone', 'Europe/Bucharest');

        $this->assertInstant('2026-12-10 23:00:00', $response->json('closing.window.starts_at'));
        $this->assertInstant('2026-12-11 22:00:00', $response->json('closing.window.ends_at'));
    }

    public function test_a_closing_wholly_covered_by_a_neighbour_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        DailyClosing::forTenant($tenantId, fn () => DailyClosing::query()->create($this->closingAttributes('2026-12-09', 'all', [
            'timezone' => 'Asia/Tokyo',
            'window_starts_at' => CarbonImmutable::parse('2026-12-09 15:00:00', 'UTC'),
            'window_ends_at' => CarbonImmutable::parse('2026-12-11 15:00:00', 'UTC'),
        ])));

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->assertSame(1, DailyClosing::query()->count());
    }

    public function test_preview_of_a_blocked_day_is_empty_with_a_warning_and_the_save_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->createSale($tenantId, $locationId, '2026-12-10 12:00:00');

        DailyClosing::forTenant($tenantId, fn () => DailyClosing::query()->create($this->closingAttributes('2026-12-09', 'all', [
            'timezone' => 'Asia/Tokyo',
            'window_starts_at' => CarbonImmutable::parse('2026-12-09 15:00:00', 'UTC'),
            'window_ends_at' => CarbonImmutable::parse('2026-12-11 15:00:00', 'UTC'),
        ])));

        $response = $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('preview.sales_count', 0)
            ->assertJsonPath('preview.gross_total', 0)
            ->assertJsonPath('preview.cash_summary.session_count', 0)
            ->assertJsonPath('preview.window.timezone', 'Europe/Budapest');

        $this->assertSame($response->json('preview.window.starts_at'), $response->json('preview.window.ends_at'));
        $this->assertSame(__('pos::pos.errors.window_overlaps_existing'), $response->json('preview.warning'));

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-12']))
            ->assertOk()
            ->assertJsonPath('preview.warning', null);
    }

    public function test_preview_before_the_last_legacy_closing_carries_the_legacy_boundary_label(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->legacyClosing($tenantId, '2026-12-09');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-08']))
            ->assertOk()
            ->assertJsonPath('preview.window.legacy_utc_boundary', true)
            ->assertJsonPath('preview.window.timezone', 'UTC');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-09']))
            ->assertOk()
            ->assertJsonPath('preview.window.legacy_utc_boundary', true);

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['date' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('preview.window.legacy_utc_boundary', false)
            ->assertJsonPath('preview.window.timezone', 'Europe/Budapest');
    }

    public function test_the_closing_is_saved_under_a_tenant_and_scope_lock_that_is_released_afterwards(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $lockName = 'pos:closing:'.$tenantId.':all';
        $heldWhileSaving = null;

        DailyClosing::creating(function () use ($lockName, &$heldWhileSaving): void {
            $competitor = Cache::lock($lockName, 1);
            $heldWhileSaving = ! $competitor->get();
        });

        try {
            $this->actingAs($manager)
                ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
                ->assertCreated();
        } finally {
            DailyClosing::flushEventListeners();
        }

        $this->assertTrue($heldWhileSaving);

        $after = Cache::lock($lockName, 1);
        $this->assertTrue($after->get());
        $after->release();
    }

    public function test_a_closing_that_cannot_get_the_scope_lock_is_rejected_without_saving(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, 'Europe/Budapest');
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->travelBack();

        $holder = Cache::lock('pos:closing:'.$tenantId.':all', 30);
        $this->assertTrue($holder->get());

        try {
            $this->actingAs($manager)
                ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('date');
        } finally {
            $holder->release();
        }

        $this->assertSame(0, DailyClosing::query()->count());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    public static function calendarEdgeProvider(): array
    {
        return [
            'year end budapest' => ['Europe/Budapest', '2026-12-31', '2026-12-30 23:00:00', '2026-12-31 23:00:00', '2027-01-01', '2027-01-01 23:00:00'],
            'year end bucharest' => ['Europe/Bucharest', '2026-12-31', '2026-12-30 22:00:00', '2026-12-31 22:00:00', '2027-01-01', '2027-01-01 22:00:00'],
            'leap day budapest' => ['Europe/Budapest', '2028-02-29', '2028-02-28 23:00:00', '2028-02-29 23:00:00', '2028-03-01', '2028-03-01 23:00:00'],
            'leap day bucharest' => ['Europe/Bucharest', '2028-02-29', '2028-02-28 22:00:00', '2028-02-29 22:00:00', '2028-03-01', '2028-03-01 22:00:00'],
        ];
    }

    #[DataProvider('calendarEdgeProvider')]
    public function test_year_end_and_leap_day_windows_are_contiguous(string $timezone, string $date, string $start, string $boundary, string $nextDate, string $nextEnd): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->setTimezone($tenantId, $timezone);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $before = CarbonImmutable::parse($boundary, 'UTC')->subSecond()->toDateTimeString();
        $this->createSale($tenantId, $locationId, $start);
        $this->createSale($tenantId, $locationId, $before);
        $this->createSale($tenantId, $locationId, $boundary);

        $first = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => $date])
            ->assertCreated()
            ->assertJsonPath('closing.closing_date', $date)
            ->assertJsonPath('closing.sales_count', 2)
            ->assertJsonPath('closing.window.timezone', $timezone);

        $second = $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => $nextDate])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);

        $this->assertInstant($start, $first->json('closing.window.starts_at'));
        $this->assertInstant($boundary, $first->json('closing.window.ends_at'));
        $this->assertInstant($boundary, $second->json('closing.window.starts_at'));
        $this->assertInstant($nextEnd, $second->json('closing.window.ends_at'));
    }

    private function cashSale(Authenticatable $manager, int $locationId): int
    {
        $response = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'cash',
                'cash_received' => '2000',
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Item',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        return (int) $response->json('sale.id');
    }

    private function legacyClosing(int $tenantId, string $date, string $scopeKey = 'all'): void
    {
        DailyClosing::forTenant($tenantId, fn () => DailyClosing::query()->create($this->closingAttributes($date, $scopeKey)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function closingAttributes(string $date, string $scopeKey, array $overrides = []): array
    {
        return array_replace([
            'closing_date' => $date,
            'location_id' => null,
            'scope_key' => $scopeKey,
            'currency_code' => 'HUF',
            'sales_count' => 0,
            'returns_count' => 0,
            'sales_net_total' => 0,
            'sales_vat_total' => 0,
            'sales_gross_total' => 0,
            'returns_net_total' => 0,
            'returns_vat_total' => 0,
            'returns_gross_total' => 0,
            'net_total' => 0,
            'vat_total' => 0,
            'gross_total' => 0,
            'vat_breakdown' => [],
            'payment_breakdown' => [],
            'cash_summary' => [],
            'note' => null,
            'actor_id' => null,
            'closed_at' => CarbonImmutable::parse($date.' 20:00:00', 'UTC'),
        ], $overrides);
    }

    private function assertInstant(string $expectedUtc, mixed $actual): void
    {
        $this->assertIsString($actual);
        $this->assertSame(
            CarbonImmutable::parse($expectedUtc, 'UTC')->getTimestamp(),
            CarbonImmutable::parse($actual)->getTimestamp(),
        );
    }

    /**
     * @param  array<string, mixed>  $window
     */
    private function windowSeconds(array $window): int
    {
        return CarbonImmutable::parse((string) $window['ends_at'])->getTimestamp()
            - CarbonImmutable::parse((string) $window['starts_at'])->getTimestamp();
    }

    private function setTimezone(int $tenantId, string $timezone): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'kft',
            'legal_name' => 'Zone Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'owner@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => $timezone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSale(int $tenantId, int $locationId, string $completedAtUtc): int
    {
        return Sale::forTenant((string) $tenantId, function () use ($locationId, $completedAtUtc): int {
            $sale = Sale::query()->create([
                'location_id' => $locationId,
                'customer_id' => null,
                'currency_code' => 'HUF',
                'payment_method' => 'card',
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
                'paid_total' => 1270,
                'change_total' => 0,
                'note' => null,
                'receipt_token' => bin2hex(random_bytes(32)),
                'actor_id' => null,
                'completed_at' => CarbonImmutable::parse($completedAtUtc, 'UTC'),
            ]);

            $sale->lines()->create([
                'product_id' => null,
                'description' => 'Probe item',
                'quantity' => '1.000',
                'unit_price_net' => 1000,
                'vat_rate_basis_points' => 2700,
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
            ]);

            return $sale->id;
        });
    }
}
