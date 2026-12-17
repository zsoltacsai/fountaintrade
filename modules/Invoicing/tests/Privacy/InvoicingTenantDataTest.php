<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Privacy\InvoicingTenantData;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class InvoicingTenantDataTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const array OTHER_MODULE_PREFIXES = ['invoicing_billingo_', 'invoicing_own_'];

    public function test_tenant_erasure_removes_the_test_and_the_production_nav_credentials(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner);
        [$otherTenantId, $otherOwner] = $this->tenantWithMember(SystemRole::Owner);

        $this->actAsTenant($otherTenantId);
        $this->actingAs($otherOwner);
        $this->directory()->save($this->credentialSet('other'), NavEnvironment::Production);

        $this->actAsTenant($tenantId);
        $this->actingAs($owner);
        $this->directory()->save($this->credentialSet('own'));
        $this->directory()->save($this->credentialSet('own'), NavEnvironment::Production);

        $this->app->make(InvoicingTenantData::class)->eraseTenant($tenantId);

        $this->assertDatabaseMissing('invoicing_nav_technical_user_settings', ['tenant_id' => $tenantId]);
        $this->assertDatabaseMissing('invoicing_nav_production_credentials', ['tenant_id' => $tenantId]);
        $this->assertDatabaseHas('invoicing_nav_production_credentials', ['tenant_id' => $otherTenantId]);
    }

    public function test_every_tenant_scoped_invoicing_table_has_an_erasure_decision(): void
    {
        $decided = [...InvoicingTenantData::ERASED_TABLES, ...InvoicingTenantData::RETAINED_TABLES];

        $this->assertSame([], array_values(array_diff($this->tenantScopedTables(), $decided)));
        $this->assertSame([], array_values(array_diff($decided, $this->tenantScopedTables())));
        $this->assertSame([], array_values(array_intersect(InvoicingTenantData::ERASED_TABLES, InvoicingTenantData::RETAINED_TABLES)));
    }

    /**
     * @return list<string>
     */
    private function tenantScopedTables(): array
    {
        $tables = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (! (str_starts_with($table, 'invoicing_') || str_starts_with($table, 'invoicingmail_')) || ! Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }

            foreach (self::OTHER_MODULE_PREFIXES as $prefix) {
                if (str_starts_with($table, $prefix)) {
                    continue 2;
                }
            }

            $tables[] = $table;
        }

        sort($tables);

        return $tables;
    }

    /**
     * @return array<string, string>
     */
    private function credentialSet(string $suffix): array
    {
        return [
            'login' => 'login-'.$suffix,
            'password' => 'password-'.$suffix,
            'tax_number' => '12345678',
            'signing_key' => 'signing-'.$suffix,
            'exchange_key' => 'exchangekey1234x',
        ];
    }

    private function directory(): NavTechnicalUserSettingsDirectory
    {
        return $this->app->make(NavTechnicalUserSettingsDirectory::class);
    }
}
