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

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');
        $lineId = (int) $sale->json('sale.lines.0.id');

        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake(['2026-12-10']));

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

        $this->assertSame('2026-12-11 23:00:00', $instant->setTimezone('UTC')->toDateTimeString());
    }

    /**
     * @return array<string, mixed>
     */
    private function cardSale(int $locationId): array
    {
        return $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null]);
    }
}
