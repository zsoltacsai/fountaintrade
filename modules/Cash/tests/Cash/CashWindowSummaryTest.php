<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashSessionData;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CashWindowSummaryTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_a_session_spanning_two_days_is_summarised_per_window(): void
    {
        [$locationId, $session, $cash] = $this->sessionSpanningTwoDays();

        $first = $cash->dailySummary(CarbonImmutable::parse('2026-12-10'), $locationId);

        $this->assertSame(10000, $first->openingFloatTotal);
        $this->assertSame(2000, $first->cashSalesTotal);
        $this->assertSame(12000, $first->expectedCashTotal);
        $this->assertSame(1, $first->openSessionCount);
        $this->assertSame(0, $first->closedSessionCount);
        $this->assertNull($first->countedCashTotal);
        $this->assertNull($first->differenceTotal);

        $second = $cash->dailySummary(CarbonImmutable::parse('2026-12-11'), $locationId);

        $this->assertSame(12000, $second->openingFloatTotal);
        $this->assertSame(3000, $second->cashSalesTotal);
        $this->assertSame(15000, $second->expectedCashTotal);
        $this->assertSame(0, $second->openSessionCount);
        $this->assertSame(1, $second->closedSessionCount);
        $this->assertSame(14900, $second->countedCashTotal);
        $this->assertSame(-100, $second->differenceTotal);
        $this->assertSame($session->id, $second->sessions[0]->sessionId);
    }

    public function test_every_window_balances_opening_plus_movements_to_the_expected_total(): void
    {
        [$locationId, , $cash] = $this->sessionSpanningTwoDays();

        foreach (['2026-12-10', '2026-12-11', '2026-12-12'] as $day) {
            $summary = $cash->dailySummary(CarbonImmutable::parse($day), $locationId);

            $this->assertSame(
                $summary->openingFloatTotal + $summary->cashSalesTotal + $summary->cashInTotal - $summary->cashOutTotal,
                $summary->expectedCashTotal,
                $day,
            );
        }
    }

    public function test_a_range_covering_both_days_counts_the_difference_once(): void
    {
        [$locationId, , $cash] = $this->sessionSpanningTwoDays();

        $range = $cash->rangeSummary(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-11'), $locationId);

        $this->assertSame(10000, $range->openingFloatTotal);
        $this->assertSame(5000, $range->cashSalesTotal);
        $this->assertSame(15000, $range->expectedCashTotal);
        $this->assertSame(14900, $range->countedCashTotal);
        $this->assertSame(-100, $range->differenceTotal);
    }

    public function test_a_window_after_the_close_carries_no_counted_cash_or_difference(): void
    {
        [$locationId, , $cash] = $this->sessionSpanningTwoDays();

        $after = $cash->dailySummary(CarbonImmutable::parse('2026-12-12'), $locationId);

        $this->assertSame(0, $after->sessionCount);
        $this->assertNull($after->differenceTotal);
    }

    public function test_an_open_session_carries_its_balance_into_a_later_empty_window(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $cash = $this->app->make(CashBook::class);

        $this->travelTo('2026-12-10 10:00:00');
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $cash->open($register->id, '10000', $manager->id);
        $cash->recordMovement($cash->current($register->id)->id, CashMovementType::In, '500', null, $manager->id);
        $cash->recordRefund($locationId, '200', 'return:#1', $manager->id);

        $later = $cash->dailySummary(CarbonImmutable::parse('2026-12-13'), $locationId);

        $this->assertSame(10300, $later->openingFloatTotal);
        $this->assertSame(0, $later->cashInTotal);
        $this->assertSame(10300, $later->expectedCashTotal);
        $this->assertSame(1, $later->openSessionCount);
    }

    /**
     * @return array{0: int, 1: CashSessionData, 2: CashBook}
     */
    private function sessionSpanningTwoDays(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $cash = $this->app->make(CashBook::class);

        $this->travelTo('2026-12-10 10:00:00');
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $session = $cash->open($register->id, '10000', $manager->id);
        $cash->recordSale($locationId, '2000', '#1', $manager->id);

        $this->travelTo('2026-12-11 09:00:00');
        $cash->recordSale($locationId, '3000', '#2', $manager->id);
        $cash->close($session->id, '14900', $manager->id);

        return [$locationId, $session, $cash];
    }
}
