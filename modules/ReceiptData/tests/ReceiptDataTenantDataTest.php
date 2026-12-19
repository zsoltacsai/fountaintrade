<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\ReceiptData\Console\RevokeProductionCredentialsCommand;
use FountainTrade\ReceiptData\Privacy\ReceiptDataTenantData;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class ReceiptDataTenantDataTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_tenant_erasure_deletes_the_production_credentials_approval_mappings_and_alerts_and_keeps_the_submissions(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $this->seedTenantData($tenantId, $owner->id);
        $this->seedTenantData($otherTenantId, null);

        $outcome = $this->app->make(ReceiptDataTenantData::class)->eraseTenant($tenantId);

        foreach (ReceiptDataTenantData::ERASED_TABLES as $table) {
            $this->assertDatabaseMissing($table, ['tenant_id' => $tenantId]);
            $this->assertDatabaseHas($table, ['tenant_id' => $otherTenantId]);
        }

        $this->assertDatabaseHas('receipt_data_submissions', ['tenant_id' => $tenantId, 'requested_by' => null]);
        $this->assertSame(1, $outcome->retained);
        $this->assertSame(1, $outcome->anonymized);
        $this->assertSame(4, $outcome->deleted);
        $this->assertSame(ReceiptDataTenantData::RETENTION_BASIS, $outcome->retentionBasis);
    }

    public function test_every_tenant_scoped_receipt_data_table_has_an_erasure_decision(): void
    {
        $decided = [...ReceiptDataTenantData::ERASED_TABLES, ...ReceiptDataTenantData::RETAINED_TABLES];
        $actual = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ((str_starts_with($table, 'receipt_data_') || str_starts_with($table, 'receiptdata_')) && Schema::hasColumn($table, 'tenant_id')) {
                $actual[] = $table;
            }
        }

        sort($actual);

        $this->assertSame([], array_values(array_diff($actual, $decided)));
        $this->assertSame([], array_values(array_diff($decided, $actual)));
        $this->assertSame([], array_values(array_intersect(ReceiptDataTenantData::ERASED_TABLES, ReceiptDataTenantData::RETAINED_TABLES)));
    }

    public function test_the_final_purge_clears_every_receipt_data_table_of_the_tenant_only(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $this->seedTenantData($tenantId, $owner->id);
        $this->seedTenantData($otherTenantId, null);

        $removed = $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertSame(5, $removed['receipt-data']);

        foreach ([...ReceiptDataTenantData::ERASED_TABLES, ...ReceiptDataTenantData::RETAINED_TABLES] as $table) {
            $this->assertDatabaseMissing($table, ['tenant_id' => $tenantId]);
            $this->assertDatabaseHas($table, ['tenant_id' => $otherTenantId]);
        }

        DB::table('tenants')->where('id', $tenantId)->delete();

        $this->assertDatabaseMissing('tenants', ['id' => $tenantId]);
    }

    public function test_the_revoke_command_deletes_the_production_credentials_and_audits_it(): void
    {
        [$tenantId] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $this->seedTenantData($tenantId, null);
        $this->seedTenantData($otherTenantId, null);

        $this->revokeCommand(['tenant' => $tenantId, '--force' => true])->assertSuccessful();

        $this->assertDatabaseMissing('receipt_data_production_credentials', ['tenant_id' => $tenantId]);
        $this->assertDatabaseHas('receipt_data_production_credentials', ['tenant_id' => $otherTenantId]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'receipt_data.production_credentials.revoked', 'tenant_id' => $tenantId]);
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'receipt_data.production_credentials.revoked', 'tenant_id' => $otherTenantId]);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function malformedTenantIds(): iterable
    {
        yield 'trailing text' => ['1abc'];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'decimal' => ['1.5'];
        yield 'empty' => [''];
        yield 'padded' => [' 1'];
        yield 'leading zero' => ['01'];
    }

    #[DataProvider('malformedTenantIds')]
    public function test_the_revoke_command_rejects_a_malformed_tenant_id_without_touching_any_tenant(string $tenantArgument): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->seedTenantData($tenantId, null);

        $this->revokeCommand(['tenant' => $tenantArgument, '--force' => true])->assertExitCode(2);

        $this->assertDatabaseHas('receipt_data_production_credentials', ['tenant_id' => $tenantId]);
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'receipt_data.production_credentials.revoked']);
    }

    public function test_the_revoke_command_without_stored_credentials_changes_nothing(): void
    {
        [$tenantId] = $this->tenantWithMember();

        $this->revokeCommand(['tenant' => $tenantId, '--force' => true])->assertSuccessful();

        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'receipt_data.production_credentials.revoked']);
    }

    private function seedTenantData(int $tenantId, ?int $requestedBy): void
    {
        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn () => $this->app->make(ReceiptDataCredentials::class)->saveProduction([
            'login' => 'production-user',
            'tax_number' => '12345678-1-42',
            'password' => 'production-password',
            'signing_key' => 'production-signing-key',
            'exchange_key' => 'abcdefghijklmnop',
        ]));

        DB::table('receipt_data_nav_vat_category_mappings')->insert([
            'tenant_id' => $tenantId,
            'vat_rate_code' => 'standard',
            'vat_treatment' => 'standard',
            'core_rate_valid_from' => '2021-01-01',
            'nav_category_name' => '27%',
            'nav_valid_from' => '2021-01-01',
            'valid_from' => '2021-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('receiptdata_production_approvals')->insert([
            'tenant_id' => $tenantId,
            'approved_by' => $requestedBy,
            'approved_at' => now(),
            'confirmed_with' => 'tax_number',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('receipt_data_deadline_alerts')->insert([
            'tenant_id' => $tenantId,
            'applicable_date' => '2026-12-01',
            'level' => 'warning',
            'notified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('receipt_data_submissions')->insert([
            'tenant_id' => $tenantId,
            'applicable_date' => '2026-12-01',
            'currency_code' => 'HUF',
            'serial_number' => '20261201-1',
            'payload' => '{}',
            'payload_hash' => str_repeat('a', 64),
            'status' => 'submitted',
            'requested_by' => $requestedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function revokeCommand(array $parameters): PendingCommand
    {
        $pending = $this->artisan(RevokeProductionCredentialsCommand::NAME, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
