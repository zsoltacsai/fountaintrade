<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Services\BillingoBuyerFingerprint;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class BillingoTenantMappingDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantA;

    private int $tenantB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableFeature('invoicing-billingo.provider');
        config(['invoicing-billingo.installation_id' => 'test-installation']);
        config(['app.key' => 'test-application-key']);
        $this->tenantA = $this->createTenant('billingo-a');
        $this->tenantB = $this->createTenant('billingo-b');
    }

    public function test_account_and_explicit_vat_mappings_are_persisted_for_the_current_tenant(): void
    {
        $this->actAsTenant($this->tenantA);
        $directory = $this->directory();

        $setting = $directory->saveSettings('101', '202');
        $mapping = $directory->mapVatRate('HU_STANDARD', 2700, '27%');

        $this->assertSame('101', $setting->invoice_block_id);
        $this->assertSame('202', $setting->seller_bank_account_id);
        $this->assertSame('27%', $directory->vatCodeFor('HU_STANDARD', 2700));
        $this->assertNull($directory->vatCodeFor('HU_STANDARD', 1800));
        $this->assertSame('HU_STANDARD', $mapping->vat_rate_code);

        $this->actAsTenant($this->tenantB);
        $this->assertNull($this->directory()->settings());
        $this->assertNull($this->directory()->vatCodeFor('HU_STANDARD', 2700));
    }

    public function test_tenant_mapping_services_are_rebuilt_when_the_application_scope_is_flushed(): void
    {
        $directory = $this->directory();
        $mapper = $this->app->make(BillingoDocumentMapper::class);
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $this->app->forgetScopedInstances();

        $this->assertNotSame($directory, $this->directory());
        $this->assertNotSame($mapper, $this->app->make(BillingoDocumentMapper::class));
        $this->assertNotSame($provider, $this->app->make(BillingoInvoiceProvider::class));
    }

    public function test_buyer_mapping_uses_a_tenant_keyed_fingerprint_without_persisting_buyer_data(): void
    {
        $this->actAsTenant($this->tenantA);
        $invoiceA = $this->invoice($this->tenantA);
        $mapping = $this->directory()->mapBuyer($invoiceA, '303');

        $this->assertSame('303', $this->directory()->partnerIdFor($invoiceA));
        $this->assertNotSame('Anna Kiss', $mapping->buyer_fingerprint);
        $this->assertStringNotContainsString('anna', $mapping->buyer_fingerprint);
        $this->assertArrayNotHasKey('buyer_name', $mapping->getAttributes());
        $this->assertArrayNotHasKey('api_key', $mapping->getAttributes());

        $this->actAsTenant($this->tenantB);
        $this->assertNull($this->directory()->partnerIdFor($this->invoice($this->tenantB)));
    }

    public function test_invoice_tenant_mismatch_fails_closed(): void
    {
        $this->actAsTenant($this->tenantB);

        $this->expectException(RuntimeException::class);
        $this->directory()->partnerIdFor($this->invoice($this->tenantA));
    }

    public function test_missing_application_key_prevents_buyer_fingerprint_generation(): void
    {
        $this->actAsTenant($this->tenantA);
        config(['app.key' => '']);

        $this->expectException(RuntimeException::class);
        $this->app->make(BillingoBuyerFingerprint::class)->forInvoice($this->invoice($this->tenantA));
    }

    public function test_provider_ids_and_vat_mappings_are_validated(): void
    {
        $this->actAsTenant($this->tenantA);
        $directory = $this->directory();

        try {
            $directory->mapVatRate('HU_STANDARD', 2700, '<script>');
            $this->fail('Invalid provider VAT code was accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Invalid Billingo VAT code.', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $directory->saveSettings('0', '202');
    }

    public function test_provider_ids_above_the_native_integer_range_are_rejected(): void
    {
        $this->actAsTenant($this->tenantA);

        $this->expectException(InvalidArgumentException::class);
        $this->directory()->saveSettings('9223372036854775808', '202');
    }

    private function directory(): BillingoTenantMappingDirectory
    {
        return $this->app->make(BillingoTenantMappingDirectory::class);
    }

    private function actAsTenant(int $tenantId): void
    {
        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
    }

    private function createTenant(string $prefix): int
    {
        return (int) DB::table('tenants')->insertGetId([
            'name' => $prefix,
            'slug' => $prefix.'-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(int $tenantId): InvoiceData
    {
        return new InvoiceData(
            id: 1,
            tenantId: $tenantId,
            status: InvoiceStatus::Draft,
            buyerName: 'Anna Kiss',
            buyerTaxNumber: '12345678-1-42',
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Fő utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: null,
            actorId: null,
            createdAt: CarbonImmutable::parse('2026-12-02T09:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-02T09:00:00+01:00'),
            lines: [new InvoiceLineData(1, 'Termék', '1', 1000, 2700, 1000, 270, 1270, 'db', 'HU_STANDARD')],
        );
    }
}
