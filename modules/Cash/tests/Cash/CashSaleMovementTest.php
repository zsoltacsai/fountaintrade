<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashSaleMovementTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_a_sale_movement_takes_the_sale_time_clamped_to_the_session_and_to_now(): void
    {
        [$locationId, $cash, $actor] = $this->openRegister('2026-12-10 08:00:00');

        $this->travelTo('2026-12-10 12:00:00');

        $this->assertSame('2026-12-10 10:30:00', $cash->recordSale($locationId, '1000', '#1', $actor, CarbonImmutable::parse('2026-12-10 10:30:00'))->occurredAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 08:00:00', $cash->recordSale($locationId, '1000', '#2', $actor, CarbonImmutable::parse('2026-12-10 07:00:00'))->occurredAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 12:00:00', $cash->recordSale($locationId, '1000', '#3', $actor, CarbonImmutable::parse('2026-12-12 09:00:00'))->occurredAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 12:00:00', $cash->recordSale($locationId, '1000', '#4', $actor)->occurredAt->format('Y-m-d H:i:s'));
    }

    public function test_the_sale_listener_passes_the_effective_sale_time_to_the_movement(): void
    {
        [$locationId, , , $tenantId] = $this->openRegister('2026-12-10 08:00:00');

        $this->travelTo('2026-12-10 12:00:00');
        event($this->completedSale($tenantId, $locationId, 7, 1500, CarbonImmutable::parse('2026-12-10 09:15:00')));

        $this->assertSame('2026-12-10 09:15:00', CarbonImmutable::parse((string) DB::table('cash_movements')->where('reference', '#7')->value('occurred_at'), config('app.timezone'))->format('Y-m-d H:i:s'));
    }

    public function test_recording_the_same_sale_twice_keeps_one_movement(): void
    {
        [$locationId, $cash, $actor] = $this->openRegister();

        $first = $cash->recordSale($locationId, '1000', '#9', $actor);
        $second = $cash->recordSale($locationId, '1000', '#9', $actor);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DB::table('cash_movements')->where('reference', '#9')->count());
        $this->assertSame(11000, (int) DB::table('cash_sessions')->value('expected_cash'));
    }

    public function test_a_sale_with_an_active_register_but_no_open_session_is_rejected_by_the_contract(): void
    {
        [$locationId, $cash, $actor] = $this->openRegister();
        $cash->close((int) DB::table('cash_sessions')->value('id'), '10000', $actor);

        try {
            $cash->recordSale($locationId, '1000', '#5', $actor);
            $this->fail('Expected the missing session to be reported.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('no_open_session', $exception->reason);
        }

        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    public function test_a_missed_sale_can_be_backfilled_by_hand_once(): void
    {
        [$locationId, , , $tenantId, $manager] = $this->openRegister();
        $sessionId = (int) DB::table('cash_sessions')->value('id');

        $payload = ['session_id' => $sessionId, 'type' => 'sale', 'amount' => '2500', 'reference' => '123', 'note' => 'late'];

        $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertCreated()->assertJsonPath('movement.type', 'sale');

        $this->assertSame('#123', DB::table('cash_movements')->where('type', 'sale')->value('reference'));
        $this->assertSame(12500, (int) DB::table('cash_sessions')->where('id', $sessionId)->value('expected_cash'));

        $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->actingAs($manager)->postJson(route('cash.movements.store'), [...$payload, 'reference' => null])->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->assertSame(1, DB::table('cash_movements')->where('type', 'sale')->count());
        $this->assertSame($tenantId, (int) DB::table('cash_movements')->value('tenant_id'));
        $this->assertSame($locationId, (int) DB::table('cash_registers')->value('location_id'));
    }

    public function test_the_same_sale_reference_is_kept_separately_by_each_tenant(): void
    {
        [$locationA, $cashA, $actorA, $tenantA, $managerA] = $this->openRegister();
        [$locationB, $cashB, $actorB, $tenantB] = $this->openRegister();

        $movementB = $cashB->recordSale($locationB, '2000', '#5', $actorB);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA);
        $movementA = $cashA->recordSale($locationA, '1000', '#5', $actorA);
        $replayA = $cashA->recordSale($locationA, '1000', '#5', $actorA);

        $this->assertNotSame($movementA->id, $movementB->id);
        $this->assertSame($movementA->id, $replayA->id);
        $this->assertSame(1000, $movementA->amount);
        $this->assertSame(2000, $movementB->amount);
        $this->assertSame(2, DB::table('cash_movements')->where('reference', '#5')->count());
        $this->assertSame(1, DB::table('cash_movements')->where('reference', '#5')->where('tenant_id', $tenantA)->count());
        $this->assertSame(1, DB::table('cash_movements')->where('reference', '#5')->where('tenant_id', $tenantB)->count());
    }

    public function test_a_refund_is_idempotent_per_reference(): void
    {
        [$locationId, $cash, $actor] = $this->openRegister();

        $first = $cash->recordRefund($locationId, '300', 'return-4', $actor);
        $second = $cash->recordRefund($locationId, '300', 'return-4', $actor);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(9700, (int) DB::table('cash_sessions')->value('expected_cash'));
    }

    public function test_a_cash_in_movement_ignores_a_reference(): void
    {
        [, , , , $manager] = $this->openRegister();
        $sessionId = (int) DB::table('cash_sessions')->value('id');

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), ['session_id' => $sessionId, 'type' => 'in', 'amount' => '100', 'reference' => '55'])
            ->assertCreated();

        $this->assertNull(DB::table('cash_movements')->where('type', 'in')->value('reference'));
    }

    /**
     * @return array{0: int, 1: CashBook, 2: int, 3: int, 4: User}
     */
    private function openRegister(string $at = '2026-12-10 08:00:00'): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $this->travelTo($at);
        $cash = $this->app->make(CashBook::class);
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $cash->open($register->id, '10000', $manager->id);

        return [$locationId, $cash, $manager->id, $tenantId, $manager];
    }
}
