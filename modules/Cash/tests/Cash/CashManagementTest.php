<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class CashManagementTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_a_manager_creates_a_register_and_a_duplicate_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('cash.registers.store'), [
                'location_id' => $locationId,
                'name' => 'Front desk',
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cash_registers', [
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'name' => 'Front desk',
            'currency_code' => 'HUF',
        ]);

        $this->actingAs($manager)
            ->post(route('cash.registers.store'), [
                'location_id' => $locationId,
                'name' => 'Second desk',
            ])
            ->assertSessionHasErrors('location_id');

        $this->assertSame(1, DB::table('cash_registers')->count());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'cash.register.created',
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_an_inactive_location_cannot_host_a_register(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, ['active' => false]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('cash.registers.store'), [
                'location_id' => $locationId,
                'name' => 'Front desk',
            ])
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, DB::table('cash_registers')->count());
    }

    public function test_a_session_moves_and_closes_with_the_counted_cash(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);

        $this->actingAs($manager)
            ->post(route('cash.open'), [
                'register_id' => $register->id,
                'opening_float' => '10000',
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHasNoErrors();

        $sessionId = (int) DB::table('cash_sessions')->value('id');

        $this->actingAs($manager)
            ->post(route('cash.movements.store'), [
                'session_id' => $sessionId,
                'type' => 'in',
                'amount' => '5000',
                'note' => 'Change fund',
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($manager)
            ->post(route('cash.movements.store'), [
                'session_id' => $sessionId,
                'type' => 'out',
                'amount' => '2000',
                'note' => 'Courier',
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHasNoErrors();

        $expected = (int) DB::table('cash_sessions')->where('id', $sessionId)->value('expected_cash');
        $this->assertSame(13000, $expected);

        $this->actingAs($manager)
            ->post(route('cash.close'), [
                'session_id' => $sessionId,
                'counted_cash' => '12900',
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHasNoErrors();

        $session = DB::table('cash_sessions')->where('id', $sessionId)->first();

        $this->assertSame('closed', $session->status);
        $this->assertSame(13000, (int) $session->expected_cash);
        $this->assertSame(12900, (int) $session->counted_cash);
        $this->assertSame(-100, (int) $session->difference);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'cash.session.opened',
            'tenant_id' => $tenantId,
            'subject_id' => $sessionId,
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'cash.session.closed',
            'tenant_id' => $tenantId,
            'subject_id' => $sessionId,
        ]);
    }

    public function test_a_second_open_session_is_rejected_and_a_closed_session_takes_no_movements(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        $session = $this->openSession($register->id);

        $this->actingAs($manager)
            ->post(route('cash.open'), [
                'register_id' => $register->id,
                'opening_float' => '1000',
            ])
            ->assertSessionHasErrors('opening_float');

        $this->actingAs($manager)
            ->post(route('cash.close'), [
                'session_id' => $session->id,
                'counted_cash' => '10000',
            ])
            ->assertRedirect(route('cash.index'));

        $this->actingAs($manager)
            ->post(route('cash.movements.store'), [
                'session_id' => $session->id,
                'type' => 'in',
                'amount' => '100',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    public function test_a_cash_sale_adds_a_movement_to_the_open_session_and_a_card_sale_does_not(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        $session = $this->openSession($register->id, '0');

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('cash_movements')->where('session_id', $session->id)->where('type', 'sale')->count());
        $this->assertSame(1270, (int) DB::table('cash_movements')->where('session_id', $session->id)->sum('amount'));

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
            ]))
            ->assertRedirect(route('pos.index'));

        $this->assertSame(2, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('cash_movements')->where('session_id', $session->id)->count());
        $this->assertSame(1270, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_the_cash_data_is_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);
        $registerB = $this->createRegister($locationB);
        $sessionB = $this->openSession($registerB->id);

        $this->actAsTenant($tenantA);
        $locationA = $this->createLocation($tenantA);
        $this->actingAs($managerA);
        $registerA = $this->createRegister($locationA);

        $this->actingAs($managerA)
            ->getJson(route('cash.index'))
            ->assertOk()
            ->assertJsonCount(1, 'registers')
            ->assertJsonPath('registers.0.name', 'Front desk');

        $this->actingAs($managerA)
            ->post(route('cash.close'), [
                'session_id' => $sessionB->id,
                'counted_cash' => '0',
            ])
            ->assertSessionHasErrors('counted_cash');

        $this->assertSame('open', (string) DB::table('cash_sessions')->where('id', $sessionB->id)->value('status'));
        $this->assertSame($registerA->id, (int) DB::table('cash_registers')->where('tenant_id', $tenantA)->value('id'));
    }

    public function test_the_contract_lists_registers_sessions_and_movements(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        $session = $this->openSession($register->id);
        $cash = $this->app->make(CashBook::class);
        $cash->recordMovement($session->id, CashMovementType::In, '500', null, null);

        $this->assertCount(1, $cash->registers());
        $this->assertSame($register->id, $cash->current($register->id)?->registerId);
        $this->assertCount(1, $cash->sessions());
        $this->assertCount(1, $cash->movements($session->id));
        $this->assertSame(10500, $cash->session($session->id)?->expectedCash);
    }

    public function test_a_manager_can_open_the_help_page(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('cash.help'))->assertOk();
    }

    public function test_a_cash_sale_without_an_active_register_logs_and_audits_the_miss(): void
    {
        $log = Log::spy();

        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHasNoErrors();

        $saleId = (int) DB::table('pos_sales')->value('id');

        $this->assertSame(0, DB::table('cash_movements')->count());

        $log->shouldHaveReceived('warning')->once()->with('cash.sale_movement_skipped', [
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'sale_id' => $saleId,
            'reason' => 'no_active_register',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'cash.sale_movement.missed',
            'tenant_id' => $tenantId,
            'subject_id' => (string) $saleId,
        ]);
    }

    public function test_a_cash_sale_without_an_open_session_is_logged_and_audited_not_swallowed(): void
    {
        $log = Log::spy();

        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->createRegister($locationId);

        event($this->completedSale($tenantId, $locationId, 41, 2000, CarbonImmutable::now()));

        $this->assertSame(0, DB::table('cash_movements')->count());
        $log->shouldHaveReceived('error')->once()->with('cash.sale_movement_failed', [
            'tenant_id' => $tenantId,
            'sale_id' => 41,
            'location_id' => $locationId,
            'reference' => '#41',
            'reason' => 'no_open_session',
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'cash.sale_movement.missed',
            'tenant_id' => $tenantId,
            'subject_id' => '41',
        ]);
    }

    public function test_an_online_cash_sale_without_an_open_session_is_rejected_when_the_location_has_a_register(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->createRegister($locationId);

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('cash_movements')->count());
    }

    public function test_a_cash_out_movement_cannot_make_expected_cash_negative(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        $session = $this->openSession($register->id, '1000');

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), [
                'session_id' => $session->id,
                'type' => 'out',
                'amount' => '5000',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        try {
            $this->app->make(CashBook::class)->recordMovement(
                $session->id,
                CashMovementType::Out,
                '5000',
                null,
                $manager->id,
            );
            $this->fail('Expected insufficient cash exception.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('insufficient_cash', $exception->reason);
        }

        $this->assertSame(0, DB::table('cash_movements')->count());
        $this->assertSame(1000, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), [
                'session_id' => $session->id,
                'type' => 'out',
                'amount' => '1000',
            ])
            ->assertCreated();

        $this->assertSame(0, (int) DB::table('cash_sessions')->where('id', $session->id)->value('expected_cash'));
    }

    public function test_record_refund_and_daily_summary_on_cash_book_contract(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $cash = $this->app->make(CashBook::class);
        $register = $cash->createRegister($locationId, 'Main', 'HUF', $manager->id);
        $session = $cash->open($register->id, '5000', $manager->id);

        $cash->recordSale($locationId, '2000', '#10', $manager->id);
        $cash->recordRefund($locationId, '1500', 'return:#3', $manager->id);

        $summary = $cash->dailySummary(CarbonImmutable::today(), $locationId);

        $this->assertSame(1, $summary->sessionCount);
        $this->assertSame(5000, $summary->openingFloatTotal);
        $this->assertSame(2000, $summary->cashSalesTotal);
        $this->assertSame(1500, $summary->cashOutTotal);
        $this->assertSame(5500, $summary->expectedCashTotal);

        $rangeSummary = $cash->rangeSummary(CarbonImmutable::today()->subDay(), CarbonImmutable::today(), $locationId);

        $this->assertSame($summary->expectedCashTotal, $rangeSummary->expectedCashTotal);
        $this->assertSame($summary->cashSalesTotal, $rangeSummary->cashSalesTotal);
        $this->assertSame($summary->cashOutTotal, $rangeSummary->cashOutTotal);
    }
}
