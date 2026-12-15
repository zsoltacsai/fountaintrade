<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests\Privacy;

use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\InvoicingBillingo\Privacy\BillingoTenantData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class BillingoTenantDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_erasure_removes_the_billingo_configuration_of_that_tenant_only(): void
    {
        $tenantId = $this->createTenant('billingo-erase');
        $otherTenantId = $this->createTenant('billingo-keep');

        foreach ([$tenantId, $otherTenantId] as $id) {
            DB::table('invoicing_billingo_settings')->insert([
                'tenant_id' => $id,
                'invoice_block_id' => '101',
                'seller_bank_account_id' => '202',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('invoicing_billingo_vat_mappings')->insert([
                'tenant_id' => $id,
                'vat_rate_code' => 'HU_STANDARD',
                'rate_basis_points' => 2700,
                'billingo_vat_code' => '27%',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('invoicing_billingo_partner_mappings')->insert([
                'tenant_id' => $id,
                'buyer_fingerprint' => str_repeat('a', 64),
                'partner_id' => '77',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $outcome = $this->app->make(BillingoTenantData::class)->eraseTenant($tenantId);

        $this->assertSame(3, $outcome->deleted);

        foreach (BillingoTenantData::ERASED_TABLES as $table) {
            $this->assertDatabaseMissing($table, ['tenant_id' => $tenantId]);
            $this->assertDatabaseHas($table, ['tenant_id' => $otherTenantId]);
        }
    }

    public function test_the_billingo_eraser_is_registered_with_the_core_erasure_chain(): void
    {
        $registered = array_map(
            static fn (TenantDataEraser $eraser): string => $eraser::class,
            iterator_to_array($this->app->tagged(TenantDataEraser::ERASER_TAG), false),
        );

        $this->assertContains(BillingoTenantData::class, $registered);
    }

    public function test_every_tenant_scoped_billingo_table_has_an_erasure_decision(): void
    {
        $tables = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (str_starts_with($table, 'invoicing_billingo_') && Schema::hasColumn($table, 'tenant_id')) {
                $tables[] = $table;
            }
        }

        sort($tables);
        $decided = [...BillingoTenantData::ERASED_TABLES, ...BillingoTenantData::RETAINED_TABLES];
        sort($decided);

        $this->assertSame($tables, $decided);
    }

    private function createTenant(string $slug): int
    {
        return (int) DB::table('tenants')->insertGetId([
            'name' => $slug,
            'slug' => $slug,
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
