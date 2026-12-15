<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\Concerns\InteractsWithTenants;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class VatMappingRecoveryTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    public function test_a_corrected_category_with_another_start_date_replaces_the_overlapping_mapping(): void
    {
        $this->seedCoreVatReferenceData();
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $rate = $this->standardRate();

        $this->assertTrue($this->mappings()->save($tenantId, $rate, '5%', $this->day('2021-01-01'), null));
        $this->assertTrue($this->mappings()->save($tenantId, $rate, '27%', $this->day('2022-01-01'), null));

        $rows = DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('27%', $rows->first()->nav_category_name);
        $this->assertNotNull($this->mappings()->findForRate($tenantId, $rate, CarbonImmutable::parse('2026-12-01', 'Europe/Budapest')));
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'receipt_data.vat_mapping.saved', 'tenant_id' => $tenantId]);
    }

    public function test_categories_with_separate_validity_periods_both_stay(): void
    {
        $this->seedCoreVatReferenceData();
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $rate = $this->standardRate();

        $this->assertTrue($this->mappings()->save($tenantId, $rate, '27%', $this->day('2020-01-01'), $this->day('2021-12-31')));
        $this->assertTrue($this->mappings()->save($tenantId, $rate, '27%', $this->day('2022-01-01'), null));

        $this->assertSame(2, DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_percentage_category_that_disagrees_with_the_rate_is_detected(): void
    {
        $this->seedCoreVatReferenceData();
        $rate = $this->standardRate();

        $this->assertFalse($this->mappings()->categoryMatchesRate('5%', $rate));
        $this->assertFalse($this->mappings()->categoryMatchesRate('18 %', $rate));
        $this->assertTrue($this->mappings()->categoryMatchesRate('27%', $rate));
        $this->assertTrue($this->mappings()->categoryMatchesRate('27,0 %', $rate));
        $this->assertTrue($this->mappings()->categoryMatchesRate('AAM', $rate));
    }

    public function test_the_settings_page_can_delete_a_mapping_and_the_delete_is_audited(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        $this->seedCoreVatReferenceData();
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $rate = $this->standardRate();
        $this->mappings()->save($tenantId, $rate, '5%', $this->day('2021-01-01'), null);
        $mappingId = (int) DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->value('id');
        DB::table('receipt_data_nav_vat_category_mappings')->insert([
            'tenant_id' => $otherTenantId,
            'vat_rate_code' => 'standard',
            'vat_treatment' => 'standard',
            'core_rate_valid_from' => $rate->validFrom->toDateString(),
            'nav_category_name' => '27%',
            'nav_valid_from' => '2021-01-01',
            'valid_from' => '2021-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherMappingId = (int) DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $otherTenantId)->value('id');

        $this->actingAs($owner)->delete(route('receipt-data.settings.vat-mappings.delete', ['mapping' => $otherMappingId]))->assertRedirect();
        $this->assertDatabaseHas('receipt_data_nav_vat_category_mappings', ['id' => $otherMappingId]);

        $this->actingAs($owner)->delete(route('receipt-data.settings.vat-mappings.delete', ['mapping' => $mappingId]))->assertRedirect();

        $this->assertDatabaseMissing('receipt_data_nav_vat_category_mappings', ['id' => $mappingId]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'receipt_data.vat_mapping.deleted', 'tenant_id' => $tenantId]);
    }

    public function test_a_delete_that_meets_a_deadlock_is_retried(): void
    {
        $this->seedCoreVatReferenceData();
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mappings()->save($tenantId, $this->standardRate(), '27%', $this->day('2021-01-01'), null);
        $mappingId = (int) DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->value('id');
        $failures = $this->failDeletesWithDeadlock(2);

        $this->assertTrue($this->mappings()->delete($tenantId, $mappingId));

        $this->assertSame(2, $failures->count);
        $this->assertDatabaseMissing('receipt_data_nav_vat_category_mappings', ['id' => $mappingId]);
    }

    public function test_a_delete_that_keeps_meeting_a_deadlock_gives_up_without_an_error(): void
    {
        $this->seedCoreVatReferenceData();
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mappings()->save($tenantId, $this->standardRate(), '27%', $this->day('2021-01-01'), null);
        $mappingId = (int) DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->value('id');
        $failures = $this->failDeletesWithDeadlock(100);

        $this->assertFalse($this->mappings()->delete($tenantId, $mappingId));

        $this->assertSame(3, $failures->count);
        $this->assertDatabaseHas('receipt_data_nav_vat_category_mappings', ['id' => $mappingId]);
    }

    private function failDeletesWithDeadlock(int $times): object
    {
        $failures = new class
        {
            public int $count = 0;
        };

        DB::beforeExecuting(static function (string $query, array $bindings, Connection $connection) use ($failures, $times): void {
            if (! str_starts_with($query, 'delete from `receipt_data_nav_vat_category_mappings`') || $failures->count >= $times) {
                return;
            }

            $failures->count++;
            $driverException = new PDOException('Deadlock found when trying to get lock');
            $driverException->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

            throw new QueryException((string) $connection->getName(), $query, $bindings, $driverException);
        });

        return $failures;
    }

    private function mappings(): NavVatCategoryMappings
    {
        return $this->app->make(NavVatCategoryMappings::class);
    }

    private function standardRate(): VatRateData
    {
        return $this->app->make(VatRateResolver::class)->resolve('HU', 'standard', BudapestCalendarDay::of(now()));
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Europe/Budapest');
    }
}
