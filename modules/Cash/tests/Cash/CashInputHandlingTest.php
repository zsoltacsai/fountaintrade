<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Cash;

use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Models\CashRegister;
use FountainTrade\Cash\Tests\Concerns\InteractsWithCashTenants;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class CashInputHandlingTest extends TestCase
{
    use InteractsWithCashTenants;
    use RefreshDatabase;

    public function test_a_decimal_comma_is_accepted_the_way_a_hungarian_keyboard_types_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $huf = $this->createRegister($this->createLocation($tenantId), 'HUF desk');
        $eur = $this->app->make(CashBook::class)->createRegister($this->createLocation($tenantId), 'EUR desk', 'EUR', $manager->id);

        $this->actingAs($manager)->postJson(route('cash.open'), ['register_id' => $huf->id, 'opening_float' => '1500,00'])->assertCreated();
        $this->actingAs($manager)->postJson(route('cash.open'), ['register_id' => $eur->id, 'opening_float' => '100,50'])->assertCreated();

        $this->assertSame([1500, 10050], DB::table('cash_sessions')->orderBy('id')->pluck('opening_float')->map(fn ($v): int => (int) $v)->all());
    }

    public function test_a_forint_amount_with_a_fraction_is_rejected_instead_of_rounded(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $session = $this->openSession($this->createRegister($this->createLocation($tenantId))->id, '10000');

        $this->actingAs($manager)
            ->postJson(route('cash.movements.store'), ['session_id' => $session->id, 'type' => 'in', 'amount' => '100.5'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->actingAs($manager)
            ->postJson(route('cash.close'), ['session_id' => $session->id, 'counted_cash' => '11500.5'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('counted_cash');

        $this->assertSame(0, DB::table('cash_movements')->count());
        $this->assertSame('open', (string) DB::table('cash_sessions')->where('id', $session->id)->value('status'));
    }

    public function test_a_session_cannot_be_opened_at_an_inactive_location(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $register = $this->createRegister($locationId);
        DB::table('inventory_locations')->where('id', $locationId)->update(['active' => false]);

        $this->actingAs($manager)
            ->postJson(route('cash.open'), ['register_id' => $register->id, 'opening_float' => '1000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('opening_float');

        $this->assertSame(0, DB::table('cash_sessions')->count());
    }

    public function test_a_concurrent_duplicate_register_is_reported_as_an_existing_register(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $armed = true;

        CashRegister::creating(static function () use (&$armed, $tenantId, $locationId): void {
            if (! $armed) {
                return;
            }

            $armed = false;
            DB::table('cash_registers')->insert([
                'tenant_id' => $tenantId,
                'location_id' => $locationId,
                'name' => 'Raced',
                'currency_code' => 'HUF',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->app->make(CashBook::class)->createRegister($locationId, 'Desk', 'HUF', $manager->id);
            $this->fail('Expected the duplicate register to be rejected.');
        } catch (CashOperationRejected $exception) {
            $this->assertSame('register_exists', $exception->reason);
        }

    }

    public function test_a_failed_audit_write_is_logged_with_enough_context_to_recover_it(): void
    {
        $log = Log::spy();
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->app->instance(AuditLog::class, new class implements AuditLog
        {
            public function record(AuditEntry $entry): void
            {
                throw new \RuntimeException('audit down');
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return [];
            }
        });

        $this->app->make(CashBook::class)->createRegister($locationId, 'Desk', 'HUF', $manager->id);

        $log->shouldHaveReceived('error')->withArgs(static fn (string $message, array $context): bool => $message === 'audit.event_failed'
            && $context['action'] === 'cash.register.created'
            && $context['tenant_id'] === $tenantId
            && isset($context['context']['register_id']))->once();
    }
}
