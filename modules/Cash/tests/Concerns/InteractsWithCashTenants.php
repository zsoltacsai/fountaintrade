<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashRegisterData;
use FountainTrade\Cash\Contracts\CashSessionData;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Events\SaleCompleted;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EnablesCashManagement;
use Tests\Concerns\SeedsCoreVatReferenceData;

trait InteractsWithCashTenants
{
    use EnablesCashManagement;
    use SeedsCoreVatReferenceData;

    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $this->seedCoreVatReferenceData();

        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Cash Store',
            'slug' => 'cash-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->enableCashManagement($tenantId);

        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('core_roles')
            ->whereNull('tenant_id')
            ->where('guard_name', TenantPermissions::GUARD)
            ->where('name', $role->value)
            ->value('id');

        DB::table('core_model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        $this->actingAs($user);

        return [$tenantId, $user];
    }

    protected function actAsTenant(int $tenantId): void
    {
        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);

        $this->withSession([
            'core.tenant' => [
                'tenant_id' => $tenantId,
                'key' => 'cash-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createLocation(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('inventory_locations')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'postal_code' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function createRegister(int $locationId, string $name = 'Front desk'): CashRegisterData
    {
        return $this->app->make(CashBook::class)
            ->createRegister($locationId, $name, 'HUF', null);
    }

    protected function openSession(int $registerId, string $openingFloat = '10000'): CashSessionData
    {
        return $this->app->make(CashBook::class)
            ->open($registerId, $openingFloat, null);
    }

    protected function completedSale(int $tenantId, int $locationId, int $saleId, int $gross, CarbonImmutable $at, int $rounding = 0): SaleCompleted
    {
        return new SaleCompleted(
            tenantId: $tenantId,
            saleId: $saleId,
            locationId: $locationId,
            customerId: null,
            currencyCode: 'HUF',
            paymentMethod: PaymentMethod::Cash,
            netTotal: $gross,
            vatTotal: 0,
            grossTotal: $gross,
            roundingTotal: $rounding,
            manualLineCount: 0,
            manualGrossTotal: 0,
            actorId: null,
            occurredAt: $at,
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function salePayload(int $locationId, array $overrides = []): array
    {
        return array_replace([
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'cash',
            'cash_received' => '2000',
            'note' => null,
            'lines' => [[
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_code' => 'standard',
            ]],
        ], $overrides);
    }
}
