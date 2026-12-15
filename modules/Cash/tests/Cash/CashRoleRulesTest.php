<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CashRoleRulesTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{SystemRole, bool}>
     */
    public static function registerCreators(): iterable
    {
        yield 'owner' => [SystemRole::Owner, true];
        yield 'manager' => [SystemRole::Manager, true];
        yield 'cashier' => [SystemRole::Cashier, false];
        yield 'accountant' => [SystemRole::Accountant, false];
    }

    #[DataProvider('registerCreators')]
    public function test_only_owner_and_manager_create_registers(SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->postJson(route('cash.registers.store'), [
            'location_id' => $locationId,
            'name' => 'Front desk',
        ]);

        if ($allowed) {
            $response->assertCreated();
            $this->assertSame(1, DB::table('cash_registers')->count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, DB::table('cash_registers')->count());
        }
    }

    public function test_the_service_refuses_a_cashier_creating_a_register(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier);

        $this->expectException(AuthorizationException::class);

        $this->createRegister($locationId);
    }

    public function test_the_service_close_requires_the_manage_permission(): void
    {
        [$sessionId, $accountant] = $this->openSessionAs(SystemRole::Accountant);

        $this->actingAs($accountant);

        try {
            $this->app->make(CashBook::class)->close($sessionId, '10000', $accountant->id);
            $this->fail('The close was not denied.');
        } catch (AuthorizationException) {
            $this->assertSame('open', DB::table('cash_sessions')->where('id', $sessionId)->value('status'));
        }
    }

    public function test_the_service_close_demands_the_justification_from_a_cashier_but_not_from_a_manager(): void
    {
        [$sessionId, $cashier] = $this->openSessionAs(SystemRole::Cashier);

        $this->actingAs($cashier);

        try {
            $this->app->make(CashBook::class)->close($sessionId, '9900', $cashier->id);
            $this->fail('The cashier closed with a difference and no justification.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('justification_required', $exception->reason);
        }

        $this->assertSame('open', DB::table('cash_sessions')->where('id', $sessionId)->value('status'));
    }

    public function test_a_cashier_cannot_close_with_a_difference_without_a_justification(): void
    {
        [$sessionId, $cashier] = $this->openSessionAs(SystemRole::Cashier);

        $this->actingAs($cashier)
            ->postJson(route('cash.close'), ['session_id' => $sessionId, 'counted_cash' => '9900'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        $this->assertSame('open', DB::table('cash_sessions')->where('id', $sessionId)->value('status'));
    }

    public function test_a_cashier_closes_with_a_difference_and_a_justification(): void
    {
        [$sessionId, $cashier] = $this->openSessionAs(SystemRole::Cashier);

        $this->actingAs($cashier)
            ->postJson(route('cash.close'), ['session_id' => $sessionId, 'counted_cash' => '9900', 'note' => '  Wrong change given  '])
            ->assertOk();

        $session = DB::table('cash_sessions')->where('id', $sessionId)->first();

        $this->assertSame('closed', $session->status);
        $this->assertSame(-100, (int) $session->difference);
        $this->assertSame('Wrong change given', $session->closing_note);
    }

    public function test_a_blank_justification_does_not_count(): void
    {
        [$sessionId, $cashier] = $this->openSessionAs(SystemRole::Cashier);

        $this->actingAs($cashier)
            ->postJson(route('cash.close'), ['session_id' => $sessionId, 'counted_cash' => '10100', 'note' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');
    }

    public function test_a_cashier_closes_a_matching_count_without_a_justification(): void
    {
        [$sessionId, $cashier] = $this->openSessionAs(SystemRole::Cashier);

        $this->actingAs($cashier)
            ->postJson(route('cash.close'), ['session_id' => $sessionId, 'counted_cash' => '10000'])
            ->assertOk();

        $this->assertNull(DB::table('cash_sessions')->where('id', $sessionId)->value('closing_note'));
    }

    public function test_a_manager_closes_with_a_difference_without_a_justification(): void
    {
        [$sessionId, $manager] = $this->openSessionAs(SystemRole::Manager);

        $this->actingAs($manager)
            ->postJson(route('cash.close'), ['session_id' => $sessionId, 'counted_cash' => '9900'])
            ->assertOk();

        $this->assertSame(-100, (int) DB::table('cash_sessions')->where('id', $sessionId)->value('difference'));
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function openSessionAs(SystemRole $role): array
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($owner);
        $register = $this->createRegister($locationId);
        $session = $this->openSession($register->id, '10000');

        $user = User::factory()->create();
        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('core_model_has_roles')->insert([
            'role_id' => DB::table('core_roles')->whereNull('tenant_id')->where('name', $role->value)->value('id'),
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return [$session->id, $user];
    }
}
