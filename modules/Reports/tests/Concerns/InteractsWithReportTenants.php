<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithReportTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, ?PlanSlug $plan = PlanSlug::Start): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Report Store',
            'slug' => 'report-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($plan !== null) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        }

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
                'key' => 'report-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
            ],
        ]);
    }

    protected function createLocation(int $tenantId, string $name = 'Main shop'): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(4)),
            'name' => $name,
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'postal_code' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function createProduct(int $tenantId, string $sku, string $name): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => $name,
            'type' => 'finished_good',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function createReturn(int $tenantId, int $locationId, int $saleId, string $returnedAt, int $net, int $vat, int $gross, string $currency = 'HUF'): int
    {
        return (int) DB::table('pos_returns')->insertGetId([
            'tenant_id' => $tenantId,
            'sale_id' => $saleId,
            'location_id' => $locationId,
            'type' => 'partial',
            'refund_method' => 'cash',
            'currency_code' => $currency,
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'reason' => null,
            'actor_id' => null,
            'returned_at' => $returnedAt,
            'created_at' => $returnedAt,
            'updated_at' => $returnedAt,
        ]);
    }

    protected function createStockLevel(int $tenantId, int $locationId, int $productId, string $quantity): void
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

    /**
     * @param  list<array{description: string, quantity: string, unit_price_net: int, vat_rate_bp: int, net_total: int, vat_total: int, gross_total: int}>  $lines
     */
    protected function createSale(int $tenantId, int $locationId, string $completedAt, array $lines, string $currency = 'HUF'): int
    {
        $net = array_sum(array_column($lines, 'net_total'));
        $vat = array_sum(array_column($lines, 'vat_total'));
        $gross = array_sum(array_column($lines, 'gross_total'));

        $saleId = (int) DB::table('pos_sales')->insertGetId([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'customer_id' => null,
            'currency_code' => $currency,
            'payment_method' => 'cash',
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'paid_total' => $gross,
            'change_total' => 0,
            'note' => null,
            'actor_id' => null,
            'completed_at' => $completedAt,
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
        ]);

        foreach ($lines as $line) {
            DB::table('pos_sale_lines')->insert([
                'tenant_id' => $tenantId,
                'sale_id' => $saleId,
                'product_id' => null,
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_net' => $line['unit_price_net'],
                'vat_rate_basis_points' => $line['vat_rate_bp'],
                'net_total' => $line['net_total'],
                'vat_total' => $line['vat_total'],
                'gross_total' => $line['gross_total'],
                'created_at' => $completedAt,
                'updated_at' => $completedAt,
            ]);
        }

        return $saleId;
    }

    protected function createPurchase(int $tenantId, int $locationId, string $supplierName, string $receivedAt, int $net, int $vat, int $gross, string $currency = 'HUF'): int
    {
        return (int) DB::table('purchasing_receipts')->insertGetId([
            'tenant_id' => $tenantId,
            'supplier_id' => null,
            'supplier_name' => $supplierName,
            'location_id' => $locationId,
            'currency_code' => $currency,
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'note' => null,
            'actor_id' => null,
            'received_at' => $receivedAt,
            'created_at' => $receivedAt,
            'updated_at' => $receivedAt,
        ]);
    }

    protected function createInvoice(int $tenantId, string $createdAt, string $buyerName, int $net, int $vat, int $gross, string $status = 'issued', ?string $type = null, string $currency = 'HUF'): int
    {
        return (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'status' => $status,
            'invoice_type' => $type,
            'issued_at' => $status === 'issued' ? $createdAt : null,
            'buyer_name' => $buyerName,
            'buyer_tax_number' => null,
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => null,
            'buyer_city' => null,
            'buyer_address_line' => null,
            'currency_code' => $currency,
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $gross,
            'note' => null,
            'actor_id' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function reportQuery(array $overrides = []): array
    {
        return array_replace([
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ], $overrides);
    }
}
