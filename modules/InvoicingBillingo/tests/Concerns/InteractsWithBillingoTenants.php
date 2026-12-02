<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithBillingoTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Invoice Store',
            'slug' => 'invoice-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'company',
            'legal_name' => 'Invoice Store Ltd.',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '6720',
            'headquarters_city' => 'Szeged',
            'headquarters_street_name' => 'Kárász',
            'contact_name' => 'Invoice Owner',
            'contact_email' => 'invoice@example.com',
            'invoice_notification_email' => 'billing@example.com',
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
                'key' => 'invoice-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function invoicePayload(array $overrides = []): array
    {
        return array_replace([
            'buyer_name' => 'Kiss Anna',
            'buyer_tax_number' => null,
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'buyer_street' => 'Fő utca',
            'buyer_house_number' => '1.',
            'note' => 'Draft note',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
            ]],
        ], $overrides);
    }
}

