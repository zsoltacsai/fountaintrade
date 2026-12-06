<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Services\SupplierInputNormalizer;
use FountainTrade\Purchasing\Services\SupplierTaxKeyRepair;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SupplierTaxNumberKeyTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function taxNumbers(): iterable
    {
        yield 'null' => [null, null];
        yield 'dashes' => ['12345678-1-23', '12345678123'];
        yield 'spaces and nbsp' => [" 12345678 \u{00A0}1 23 ", '12345678123'];
        yield 'en dash' => ["12345678\u{2013}1\u{2013}23", '12345678123'];
        yield 'letters are uppercased' => ['hu12345678', 'HU12345678'];
    }

    #[DataProvider('taxNumbers')]
    public function test_the_tax_number_key_ignores_formatting(?string $taxNumber, ?string $expected): void
    {
        $this->assertSame($expected, SupplierInputNormalizer::taxNumberKey($taxNumber));
    }

    public function test_the_name_key_ignores_case_and_repeated_whitespace_but_keeps_accents(): void
    {
        $this->assertSame('kovács kft.', SupplierInputNormalizer::nameKey("  Kovács \u{00A0}  KFT. "));
        $this->assertNotSame(SupplierInputNormalizer::nameKey('Kovács'), SupplierInputNormalizer::nameKey('Kovacs'));
        $this->assertNull(SupplierInputNormalizer::nameKey('   '));
        $this->assertNull(SupplierInputNormalizer::nameKey(null));
    }

    public function test_the_form_writes_the_key_squashes_the_name_and_keeps_the_displayed_tax_number(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->post(route('purchasing.suppliers.store'), $this->supplierPayload([
            'name' => '  Key   supplier ',
            'tax_number' => '12345678-1-23',
        ]))->assertRedirect(route('purchasing.index'));

        $supplier = Supplier::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();
        $this->assertSame('Key supplier', $supplier->name);
        $this->assertSame('12345678-1-23', $supplier->tax_number);
        $this->assertSame('12345678123', $supplier->tax_number_key);

        $this->actingAs($owner)->put(route('purchasing.suppliers.update', ['supplier' => $supplier->id]), $this->supplierPayload([
            'name' => 'Key supplier',
            'tax_number' => '98765432-2-11',
        ]))->assertRedirect(route('purchasing.index'));

        $this->assertSame('98765432211', $supplier->refresh()->tax_number_key);

        $this->actingAs($owner)->put(route('purchasing.suppliers.update', ['supplier' => $supplier->id]), $this->supplierPayload([
            'name' => 'Key supplier',
            'tax_number' => null,
        ]))->assertRedirect(route('purchasing.index'));

        $this->assertNull($supplier->refresh()->tax_number_key);
    }

    public function test_the_import_run_id_is_optional_on_the_events_and_only_audited_when_present(): void
    {
        $plain = new SupplierCreated(1, 2, 'Acme', 3, now()->toImmutable());
        $imported = new SupplierUpdated(1, 2, 'Acme', 3, now()->toImmutable(), 55);

        $this->assertNull($plain->importRunId);
        $this->assertArrayNotHasKey('import_run_id', $plain->toAuditContext());
        $this->assertSame(55, $imported->toAuditContext()['import_run_id'] ?? null);
    }

    public function test_the_backfill_command_fills_missing_keys_and_leaves_set_ones(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $legacy = $this->createSupplier($tenantId, ['name' => 'Legacy', 'tax_number' => '12345678-1-23']);
        $set = $this->createSupplier($tenantId, ['name' => 'Set', 'tax_number' => '11111111-1-11', 'tax_number_key' => 'KEPT']);
        $none = $this->createSupplier($tenantId, ['name' => 'None']);
        DB::table('purchasing_suppliers')->whereIn('id', [$legacy->id, $none->id])->update(['tax_number_key' => null]);

        $this->assertSame(0, Artisan::call('ft:purchasing:backfill-supplier-tax-number-key'));

        $this->assertSame('12345678123', DB::table('purchasing_suppliers')->where('id', $legacy->id)->value('tax_number_key'));
        $this->assertSame('KEPT', DB::table('purchasing_suppliers')->where('id', $set->id)->value('tax_number_key'));
        $this->assertNull(DB::table('purchasing_suppliers')->where('id', $none->id)->value('tax_number_key'));
    }

    public function test_the_backfill_command_runs_in_the_deploy_expand_step(): void
    {
        $this->assertContains('ft:purchasing:backfill-supplier-tax-number-key', (array) config('deploy.expand_commands'));
    }

    public function test_the_lazy_repair_fixes_rows_written_without_a_key_for_one_tenant_only(): void
    {
        [$tenantA] = $this->tenantWithMember();
        [$tenantB] = $this->tenantWithMember();
        $a = $this->createSupplier($tenantA, ['name' => 'A', 'tax_number' => '12345678-1-23']);
        $b = $this->createSupplier($tenantB, ['name' => 'B', 'tax_number' => '12345678-1-23']);
        DB::table('purchasing_suppliers')->whereIn('id', [$a->id, $b->id])->update(['tax_number_key' => null]);

        $this->actAsTenant($tenantA);
        $this->app->make(SupplierTaxKeyRepair::class)->ensure($tenantA);

        $this->assertSame('12345678123', DB::table('purchasing_suppliers')->where('id', $a->id)->value('tax_number_key'));
        $this->assertNull(DB::table('purchasing_suppliers')->where('id', $b->id)->value('tax_number_key'));
    }
}
