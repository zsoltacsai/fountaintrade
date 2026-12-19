<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolOutcome;
use FountainTrade\Ai\Tools\ToolResult;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SalesSummaryTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
    }

    private function summary(int $userId, int $tenantId, string $from, string $to): ToolResult
    {
        return $this->app->make(ToolRunner::class)->run(new Principal($userId, $tenantId), 'sales_summary', ['from' => $from, 'to' => $to]);
    }

    public function test_it_sums_the_sales_per_day_in_the_company_time_zone(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Manager);
        $this->sale($tenantId, '2026-12-10 08:00:00', 1000);
        $this->sale($tenantId, '2026-12-10 09:30:00', 500);
        $this->sale($tenantId, '2026-12-10 23:30:00', 700);
        $this->sale($tenantId, '2026-12-12 10:00:00', 300);

        $result = $this->summary($user->id, $tenantId, '2026-12-10', '2026-12-12');

        $this->assertSame(ToolOutcome::Ok, $result->outcome);
        $this->assertSame([
            ['date' => '2026-12-10', 'currency' => 'HUF', 'sales_count' => 2, 'net_total_minor' => 1500, 'vat_total_minor' => 0, 'gross_total_minor' => 1500],
            ['date' => '2026-12-11', 'currency' => 'HUF', 'sales_count' => 1, 'net_total_minor' => 700, 'vat_total_minor' => 0, 'gross_total_minor' => 700],
            ['date' => '2026-12-12', 'currency' => 'HUF', 'sales_count' => 1, 'net_total_minor' => 300, 'vat_total_minor' => 0, 'gross_total_minor' => 300],
        ], $result->rows);
        $this->assertSame(['from' => '2026-12-10', 'to' => '2026-12-12', 'days' => 3], $result->summary);
    }

    public function test_a_range_across_the_summer_time_change_keeps_the_local_dates(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Manager);
        $this->sale($tenantId, '2027-03-27 23:30:00', 100);
        $this->sale($tenantId, '2027-03-28 05:00:00', 200);
        $this->sale($tenantId, '2027-03-28 21:30:00', 400);
        $this->sale($tenantId, '2027-03-28 22:30:00', 800);

        $result = $this->summary($user->id, $tenantId, '2027-03-26', '2027-03-30');

        $this->assertSame(
            [['2027-03-28', 3, 700], ['2027-03-29', 1, 800]],
            array_map(static fn (array $row): array => [$row['date'], $row['sales_count'], $row['gross_total_minor']], $result->rows),
        );
    }

    public function test_it_aggregates_in_the_database_with_a_constant_number_of_queries(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Manager);
        $this->sale($tenantId, '2026-12-10 08:00:00', 100);
        $counts = [];

        foreach ([1, 40] as $extra) {
            for ($index = 0; $index < $extra; $index++) {
                $this->sale($tenantId, '2026-12-11 08:00:00', 10);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->summary($user->id, $tenantId, '2026-12-01', '2026-12-31');
            $counts[] = count(array_filter(DB::getQueryLog(), static fn (array $entry): bool => str_contains((string) $entry['query'], 'pos_sales')));
            DB::disableQueryLog();
        }

        $this->assertSame($counts[0], $counts[1]);
        $this->assertLessThanOrEqual(2, $counts[1]);
    }

    public function test_it_rejects_a_reversed_or_overlong_range(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Manager);

        $reversed = $this->summary($user->id, $tenantId, '2026-12-10', '2026-12-09');
        $overlong = $this->summary($user->id, $tenantId, '2026-01-01', '2026-12-31');
        $longest = $this->summary($user->id, $tenantId, '2026-10-01', '2026-12-31');
        $tooLong = $this->summary($user->id, $tenantId, '2026-09-30', '2026-12-31');

        $this->assertSame(['to'], $reversed->invalidFields);
        $this->assertSame(['to'], $overlong->invalidFields);
        $this->assertSame(ToolOutcome::Ok, $longest->outcome);
        $this->assertSame(['to'], $tooLong->invalidFields);
    }

    public function test_it_does_not_count_the_sales_of_another_tenant(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant] = $this->tenantWithMember();
        $this->sale($tenantId, '2026-12-10 08:00:00', 111);
        $this->sale($otherTenant, '2026-12-10 08:00:00', 999999);

        $result = $this->summary($user->id, $tenantId, '2026-12-10', '2026-12-10');

        $this->assertSame(111, $result->rows[0]['gross_total_minor']);
        $this->assertCount(1, $result->rows);
    }
}
