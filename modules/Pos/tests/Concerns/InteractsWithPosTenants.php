<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithPosTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $this->seedVatRates();

        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'POS Store',
            'slug' => 'pos-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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

        return [$tenantId, $user];
    }

    protected function actAsTenant(int $tenantId): void
    {
        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);

        $this->withSession([
            'core.tenant' => [
                'tenant_id' => $tenantId,
                'key' => 'pos-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProduct(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('catalog_products')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'sku' => 'SKU-'.bin2hex(random_bytes(3)),
            'name' => 'Test product',
            'type' => 'finished_good',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createCustomer(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('customers_customers')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'name' => 'Test customer',
            'type' => 'private_person',
            'email' => null,
            'phone' => null,
            'tax_number' => null,
            'country_code' => 'HU',
            'postal_code' => null,
            'city' => null,
            'address_line' => null,
            'notes' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function setStock(int $tenantId, int $locationId, int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedVatRates(): void
    {
        $rates = [
            ['standard', 2700, 'standard', 'Általános ÁFA', 'Standard VAT', '2012-01-01'],
            ['reduced_1', 1800, 'reduced', 'Kedvezményes ÁFA 18%', 'Reduced VAT 18%', '2009-07-01'],
            ['reduced_2', 500, 'reduced', 'Kedvezményes ÁFA 5%', 'Reduced VAT 5%', '2004-05-01'],
            ['zero', 0, 'zero_rated', '0%-os ÁFA', 'Zero-rated VAT', '2004-05-01'],
            ['aam', 0, 'subject_exempt', 'Alanyi adómentes', 'Subject-exempt', '2004-05-01'],
            ['tam', 0, 'activity_exempt', 'Tárgyi adómentes', 'Activity-exempt', '2004-05-01'],
        ];

        foreach ($rates as [$code, $basisPoints, $treatment, $nameHu, $nameEn, $validFrom]) {
            DB::table('core_vat_rates')->updateOrInsert(
                ['country_code' => 'HU', 'code' => $code, 'valid_from' => $validFrom],
                [
                    'name_hu' => $nameHu,
                    'name_en' => $nameEn,
                    'rate_basis_points' => $basisPoints,
                    'treatment' => $treatment,
                    'valid_to' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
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
