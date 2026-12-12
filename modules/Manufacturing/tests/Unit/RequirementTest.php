<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Unit;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Support\Requirement;
use PHPUnit\Framework\TestCase;

final class RequirementTest extends TestCase
{
    public function test_the_gross_requirement_scales_with_the_plan_and_the_loss(): void
    {
        $this->assertSame(2_750, Requirement::grossMillis(500, 10_000, 2_000, 1_000));
        $this->assertSame(35, Requirement::grossMillis(7, 10_000, 2_000, 0));
    }

    public function test_a_fraction_of_a_thousandth_rounds_up(): void
    {
        $this->assertSame(334, Requirement::grossMillis(1, 1_000_000, 3_000, 0));
        $this->assertSame(1, Requirement::grossMillis(1, 1, 3_000, 0));
    }

    public function test_a_huge_requirement_does_not_overflow_but_is_refused(): void
    {
        $this->expectException(InvalidProduction::class);

        Requirement::grossMillis(999_999_999_999, 999_999_999_999, 1_000, 9_999);
    }

    public function test_the_prorated_requirement_rounds_up_and_reaches_the_total_at_the_plan(): void
    {
        $this->assertSame(1_100, Requirement::proratedMillis(2_750, 4_000, 10_000));
        $this->assertSame(14, Requirement::proratedMillis(35, 4_000, 10_000));
        $this->assertSame(2_750, Requirement::proratedMillis(2_750, 10_000, 10_000));
        $this->assertSame(0, Requirement::proratedMillis(2_750, 0, 10_000));
        $this->assertSame(3_025, Requirement::proratedMillis(2_750, 11_000, 10_000));
    }
}
