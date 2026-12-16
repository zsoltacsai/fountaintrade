<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Sales\SaleSubmissionLedger;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClosingRulesTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_only_a_finished_day_can_be_closed(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2027-06-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->assertSame(0, DailyClosing::query()->count());

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-09'])
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_the_default_closing_date_is_the_last_finished_day(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index'))
            ->assertOk()
            ->assertJsonPath('last_finished_date', '2026-12-09');

        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-09'])
            ->assertCreated()
            ->assertJsonPath('closing.closing_date', '2026-12-09');
    }

    public function test_a_sale_after_a_closing_is_counted_by_the_next_closing(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();

        $this->travelTo('2026-12-11 08:00:00');
        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);

        $this->travelTo('2026-12-11 18:30:00');
        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();

        $this->travelTo('2026-12-12 08:00:00');
        $this->actingAs($manager)
            ->postJson(route('pos.closings.store'), ['date' => '2026-12-11'])
            ->assertCreated()
            ->assertJsonPath('closing.sales_count', 1);
    }

    public function test_a_sale_or_return_on_a_closed_window_is_rejected(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');
        $lineId = (int) $sale->json('sale.lines.0.id');

        DailyClosing::forTenant($tenantId, fn () => DailyClosing::query()->create([
            'closing_date' => '2026-12-10',
            'location_id' => null,
            'scope_key' => 'all',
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
            'closed_at' => CarbonImmutable::parse('2026-12-10 11:00:00', 'UTC'),
        ]));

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

    public function test_a_cash_sale_needs_an_open_cash_session_when_the_location_has_a_register(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $register = $cash->createRegister($locationId, 'Front Desk', 'HUF', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('cash_movements')->count());

        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();

        $cash->open($register->id, '5000', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();

        $this->assertSame(1, DB::table('cash_movements')->where('type', 'sale')->count());
    }

    public function test_a_cash_sale_without_any_register_at_the_location_stays_possible(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $otherLocationId = $this->createLocation($tenantId, ['code' => 'OTHER']);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $this->actingAs($manager);
        $cash->createRegister($otherLocationId, 'Other Desk', 'HUF', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();
    }

    public function test_a_sale_and_a_return_take_the_tenant_share_lock_before_their_other_statements(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $statements = $this->statements(fn () => $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated());
        $lock = $this->firstIndex($statements, fn (string $sql): bool => $this->isTenantLock($sql, 'lock in share mode'));
        $insert = $this->firstIndex($statements, static fn (string $sql): bool => str_starts_with($sql, 'insert into `pos_sales`'));

        $this->assertNotNull($lock);
        $this->assertNotNull($insert);
        $this->assertLessThan($insert, $lock);

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');

        $statements = $this->statements(fn () => $this->actingAs($manager)->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'])->assertCreated());
        $lock = $this->firstIndex($statements, fn (string $sql): bool => $this->isTenantLock($sql, 'lock in share mode'));
        $saleLock = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `pos_sales`') && str_contains($sql, 'for update'));

        $this->assertNotNull($lock);
        $this->assertNotNull($saleLock);
        $this->assertLessThan($saleLock, $lock);
    }

    public function test_an_idempotent_sale_takes_the_tenant_share_lock_before_any_consistent_read_of_its_transaction(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $statements = $this->statements(fn () => $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->cardSale($locationId), [SaleSubmissionLedger::HEADER => (string) Str::uuid()])
            ->assertCreated());

        $ledger = $this->firstIndex($statements, static fn (string $sql): bool => str_starts_with($sql, 'insert into `'.SaleSubmissionLedger::TABLE.'`'));
        $lock = $this->firstIndex($statements, fn (string $sql): bool => $this->isTenantLock($sql, 'lock in share mode'));

        $this->assertNotNull($ledger);
        $this->assertNotNull($lock);
        $this->assertLessThan($lock, $ledger);

        foreach (array_slice($statements, $ledger + 1, $lock - $ledger - 1) as $between) {
            $this->assertFalse(str_starts_with($between, 'select'), 'A consistent read ran before the tenant lock: '.$between);
        }
    }

    public function test_a_closing_takes_the_tenant_exclusive_lock_before_reading_anything(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('pos.store'), $this->cardSale($locationId))->assertCreated();
        $this->travelTo('2026-12-11 12:00:00');

        $statements = $this->statements(fn () => $this->actingAs($manager)->postJson(route('pos.closings.store'), ['date' => '2026-12-10'])->assertCreated());
        $lock = $this->firstIndex($statements, fn (string $sql): bool => $this->isTenantLock($sql, 'for update'));
        $closingRead = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `pos_daily_closings`') && str_contains($sql, 'for update'));
        $report = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `pos_sales`'));

        $this->assertNotNull($lock);
        $this->assertNotNull($closingRead);
        $this->assertNotNull($report);
        $this->assertLessThan($closingRead, $lock);
        $this->assertLessThan($report, $lock);
        $this->assertSame(1, DailyClosing::query()->count());
    }

    /**
     * @param  callable(): mixed  $work
     * @return list<string>
     */
    private function statements(callable $work): array
    {
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });

        $work();

        return $statements;
    }

    /**
     * @param  list<string>  $statements
     * @param  callable(string): bool  $matches
     */
    private function firstIndex(array $statements, callable $matches): ?int
    {
        foreach ($statements as $index => $sql) {
            if ($matches($sql)) {
                return $index;
            }
        }

        return null;
    }

    private function isTenantLock(string $sql, string $mode): bool
    {
        return str_contains($sql, 'from `tenants`') && str_contains($sql, $mode);
    }

    /**
     * @return array<string, mixed>
     */
    private function cardSale(int $locationId): array
    {
        return $this->salePayload($locationId, ['payment_method' => 'card', 'cash_received' => null]);
    }
}
