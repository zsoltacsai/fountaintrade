<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashLimitsAndIdempotencyTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_the_index_lists_an_open_session_even_when_twenty_newer_sessions_exist(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $registerA = $this->createRegister($this->createLocation($tenantId), 'A');
        $registerB = $this->createRegister($this->createLocation($tenantId), 'B');
        $sessionA = $this->openSession($registerA->id);
        $cash = $this->app->make(CashBook::class);

        for ($i = 0; $i < 21; $i++) {
            $this->travelTo(now()->addMinute());
            $session = $cash->open($registerB->id, '0', $manager->id);
            $cash->close($session->id, '0', $manager->id);
        }

        $this->actingAs($manager)
            ->getJson(route('cash.index'))
            ->assertOk()
            ->assertJsonCount(1, 'open_sessions')
            ->assertJsonPath('open_sessions.0.id', $sessionA->id);
    }

    public function test_amounts_above_the_documented_limit_are_rejected_with_a_validation_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $huf = $this->createRegister($this->createLocation($tenantId), 'HUF desk');
        $eur = $this->app->make(CashBook::class)->createRegister($this->createLocation($tenantId), 'EUR desk', 'EUR', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('cash.open'), ['register_id' => $eur->id, 'opening_float' => '30000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('opening_float');

        $session = $this->openSession($huf->id, '999999999');

        $request = ['session_id' => $session->id, 'type' => 'in', 'amount' => '999999999'];

        $this->actingAs($manager)->postJson(route('cash.movements.store'), $request)->assertCreated();
        $this->actingAs($manager)->postJson(route('cash.movements.store'), $request)->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertSame(1999999998, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));

        $eurSession = $this->app->make(CashBook::class)->open($eur->id, '1000', $manager->id);

        $this->actingAs($manager)
            ->postJson(route('cash.close'), ['session_id' => $eurSession->id, 'counted_cash' => '999999999.99'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('counted_cash');

        $this->assertSame('open', (string) DB::table('cash_sessions')->where('id', $eurSession->id)->value('status'));
    }

    public function test_a_pos_sale_above_the_limit_is_rejected_instead_of_overflowing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->openSession($this->createRegister($locationId)->id, '999999999');
        $cash = $this->app->make(CashBook::class);
        $cash->recordSale($locationId, '999999999', '#1', $manager->id);

        try {
            $cash->recordSale($locationId, '999999999', '#2', $manager->id);
            $this->fail('Expected the limit to be enforced.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('amount_too_large', $exception->reason);
        }

        $this->assertSame(1, DB::table('cash_movements')->count());
    }

    public function test_the_same_submission_key_records_the_movement_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $session = $this->openSession($this->createRegister($this->createLocation($tenantId))->id, '1000');
        $payload = ['session_id' => $session->id, 'type' => 'in', 'amount' => '500', 'operation_key' => 'b6a1c7e2-4d1f-4a39-9d52-0c1f3e8a7b10'];

        $first = $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertCreated();
        $second = $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertCreated();

        $this->assertSame($first->json('movement.id'), $second->json('movement.id'));
        $this->assertSame(1, DB::table('cash_movements')->count());
        $this->assertSame(1500, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), [...$payload, 'amount' => '900'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('operation_key');

        $this->assertSame(1500, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_a_replayed_submission_returns_the_original_movement_after_the_session_was_closed(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $session = $this->openSession($this->createRegister($this->createLocation($tenantId))->id, '1000');
        $payload = ['session_id' => $session->id, 'type' => 'in', 'amount' => '500', 'note' => 'float top-up', 'operation_key' => 'c7b2d8f3-5e20-4b4a-8e63-1d2a4f9b8c21'];

        $first = $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertCreated();
        $this->app->make(CashBook::class)->close($session->id, '1500', $manager->id);
        $replay = $this->actingAs($manager)->postJson(route('cash.movements.store'), $payload)->assertCreated();

        $this->assertSame($first->json('movement.id'), $replay->json('movement.id'));
        $this->assertSame(1, DB::table('cash_movements')->count());

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), [...$payload, 'operation_key' => 'd8c3e9a4-6f31-4c5b-9f74-2e3b5a0c9d32'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
        $this->assertSame(1, DB::table('cash_movements')->count());
    }

    public function test_the_same_key_with_another_reference_or_note_is_a_duplicate_operation(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $session = $this->openSession($this->createRegister($this->createLocation($tenantId))->id, '1000');
        $sale = ['session_id' => $session->id, 'type' => 'sale', 'amount' => '500', 'reference' => '12', 'note' => 'first', 'operation_key' => 'e9d4f0b5-7a42-4d6c-a085-3f4c6b1d0e43'];
        $this->actingAs($manager)->postJson(route('cash.movements.store'), $sale)->assertCreated();

        foreach ([['reference' => '13'], ['note' => 'second'], ['note' => null]] as $change) {
            $this->actingAs($manager)
                ->postJson(route('cash.movements.store'), [...$sale, ...$change])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('operation_key');
        }

        $this->actingAs($manager)->postJson(route('cash.movements.store'), $sale)->assertCreated();
        $this->assertSame(1, DB::table('cash_movements')->count());
        $this->assertSame(1500, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_a_replayed_refund_keeps_one_movement(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->openSession($this->createRegister($locationId)->id, '5000');
        $cash = $this->app->make(CashBook::class);

        $first = $cash->recordRefund($locationId, '1000', 'return:#4', $manager->id);
        $second = $cash->recordRefund($locationId, '1000', 'return:#4', $manager->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DB::table('cash_movements')->count());
        $this->assertSame(4000, (int) DB::table('cash_sessions')->value('expected_cash'));
    }

    public function test_the_database_refuses_a_second_movement_with_the_same_reference_per_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $session = $this->openSession($this->createRegister($this->createLocation($tenantId))->id);
        $this->app->make(CashBook::class)->recordMovement($session->id, CashMovementType::Sale, '100', null, $manager->id, '#77');

        $row = [
            'tenant_id' => $tenantId,
            'session_id' => $session->id,
            'type' => 'sale',
            'amount' => 100,
            'reference' => '#77',
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('cash_movements')->insert($row);
    }
}
