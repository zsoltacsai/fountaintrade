<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Closings\ClosedDayGuard;
use FountainTrade\Pos\Closings\NeverSubmittedDays;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use FountainTrade\Pos\Tests\Concerns\SubmittedDaysFake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SubmittedDayTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_submitted_day_rejects_online_sales_returns_and_stornos(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $lookup = new SubmittedDaysFake([]);
        $this->app->instance(SubmittedDayLookup::class, $lookup);

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');
        $lineId = (int) $sale->json('sale.lines.0.id');

        $lookup->localDates = ['2026-12-10'];

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->cardSale($locationId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $saleId]), ['refund_method' => 'card', 'lines' => [['sale_line_id' => $lineId, 'quantity' => '1']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale');

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_returns')->count());
    }

    public function test_a_day_the_lookup_does_not_report_stays_open(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $lookup = new SubmittedDaysFake(['2026-12-01']);
        $this->app->instance(SubmittedDayLookup::class, $lookup);

        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();

        $this->assertGreaterThan(0, $lookup->calls);
        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    public function test_without_an_implementation_no_day_is_submitted(): void
    {
        $this->app->bind(SubmittedDayLookup::class, NeverSubmittedDays::class);
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->assertInstanceOf(NeverSubmittedDays::class, $this->app->make(SubmittedDayLookup::class));

        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
    }

    public function test_the_locked_recheck_and_the_plain_check_both_ask_the_lookup(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $lookup = new SubmittedDaysFake(['2026-12-10']);
        $this->app->instance(SubmittedDayLookup::class, $lookup);
        $guard = $this->app->make(ClosedDayGuard::class);
        $submitted = CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC');
        $open = CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC');

        $this->assertTrue($guard->isClosed($locationId, $submitted));
        $this->assertTrue($guard->isClosedUnderLock($locationId, $submitted));
        $this->assertFalse($guard->isClosed($locationId, $open));
        $this->assertFalse($guard->isClosedUnderLock($locationId, $open));
        $this->assertSame(4, $lookup->calls);
    }

    public function test_the_first_open_instant_skips_the_submitted_days(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake(['2026-12-10', '2026-12-11']));
        $guard = $this->app->make(ClosedDayGuard::class);

        $instant = $guard->firstOpenInstant($locationId, CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));

        $this->assertInstanceOf(CarbonImmutable::class, $instant);
        $this->assertSame('2026-12-11 23:00:00', $instant->setTimezone('UTC')->toDateTimeString());
    }

    public function test_the_first_open_instant_walks_a_run_of_submitted_days_longer_than_ten(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $days = [];

        for ($day = 10; $day <= 24; $day++) {
            $days[] = sprintf('2026-12-%02d', $day);
        }

        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake($days));
        $guard = $this->app->make(ClosedDayGuard::class);

        $instant = $guard->firstOpenInstant($locationId, CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));

        $this->assertInstanceOf(CarbonImmutable::class, $instant);
        $this->assertSame('2026-12-24 23:00:00', $instant->setTimezone('UTC')->toDateTimeString());
        $this->assertFalse($guard->isClosed($locationId, $instant));
    }

    public function test_the_first_open_instant_gives_up_instead_of_returning_a_closed_instant(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake([], everyDay: true));
        $guard = $this->app->make(ClosedDayGuard::class);

        $this->assertNull($guard->firstOpenInstant($locationId, CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC')));
    }

    /**
     * @return array<string, mixed>
     */
    private function cardSale(int $locationId): array
    {
        return $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null]);
    }
}
