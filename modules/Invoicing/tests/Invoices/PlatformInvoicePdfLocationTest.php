<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Invoices\InvalidPlatformRetention;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Invoices\InvoicePdfLocation;
use FountainTrade\Invoicing\Invoices\PlatformObjectLock;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PlatformInvoicePdfLocationTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.7\ninvoice-content\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
        Storage::fake('s3');
    }

    public function test_the_platform_tenant_pdf_goes_under_the_platform_prefix_and_other_tenants_keep_the_tenant_prefix(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $platform = $this->issuedInvoice($platformTenant, $platformManager);
        $other = $this->issuedInvoice($otherTenant, $otherManager);
        $hash = hash('sha256', self::PDF);

        $this->actAsTenant($platformTenant);
        $platformPath = $this->app->make(InvoicePdfArchive::class)->store($platform, self::PDF);
        $this->actAsTenant($otherTenant);
        $otherPath = $this->app->make(InvoicePdfArchive::class)->store($other, self::PDF);

        $this->assertSame(sprintf('platform/invoices/%d/%s.pdf', $platform->id, $hash), $platformPath);
        $this->assertSame(sprintf('tenants/%d/invoices/%d/%s.pdf', $otherTenant, $other->id, $hash), $otherPath);
        Storage::disk('s3')->assertExists($platformPath);
        Storage::disk('s3')->assertExists($otherPath);

        $this->actAsTenant($platformTenant);
        $this->assertSame(self::PDF, $this->app->make(InvoicePdfArchive::class)->contents($platform->fresh()));
    }

    public function test_a_platform_pdf_stored_before_the_prefix_change_stays_readable_and_can_be_stored_again_but_not_with_other_content(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);
        $archive = $this->app->make(InvoicePdfArchive::class);
        $legacyPath = $archive->store($invoice, self::PDF);
        $this->assertStringStartsWith('tenants/', $legacyPath);

        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $stored = $invoice->fresh();

        $this->assertSame($legacyPath, $archive->store($stored, self::PDF));
        $this->assertSame(self::PDF, $archive->contents($stored->fresh()));

        $this->expectException(InvalidInvoice::class);
        $archive->store($stored->fresh(), "%PDF-1.7\nother-content\n%%EOF");
    }

    public function test_the_pruner_deletes_a_pdf_under_the_platform_prefix_and_a_legacy_one_but_skips_a_foreign_path(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        $legacy = $this->issuedInvoice($platformTenant, $platformManager);
        $legacyPath = $this->app->make(InvoicePdfArchive::class)->store($legacy, self::PDF);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $current = $this->issuedInvoice($platformTenant, $platformManager);
        $currentPath = $this->app->make(InvoicePdfArchive::class)->store($current, "%PDF-1.7\ncurrent\n%%EOF");
        $foreign = $this->issuedInvoice($platformTenant, $platformManager);
        Storage::disk('s3')->put('elsewhere/file.pdf', self::PDF);
        DB::table('invoicing_invoices')->where('id', $foreign->id)->update(['pdf_path' => 'elsewhere/file.pdf']);
        DB::table('invoicing_invoices')->whereIn('id', [$legacy->id, $current->id, $foreign->id])->update(['invoice_date' => CarbonImmutable::now()->subYears(14)->toDateString()]);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-pdfs'));
        $this->assertStringContainsString('unexpected_path', Artisan::output());

        Storage::disk('s3')->assertMissing($legacyPath);
        Storage::disk('s3')->assertMissing($currentPath);
        Storage::disk('s3')->assertExists('elsewhere/file.pdf');
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($foreign->id)->pdf_deleted_at);
    }

    public function test_the_object_lock_is_off_by_default_and_adds_nothing_to_the_upload(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);

        $options = $this->app->make(InvoicePdfLocation::class)->putOptions($invoice);

        $this->assertSame(['visibility' => 'private', 'ContentType' => 'application/pdf'], $options);
        $this->assertFalse($this->app->make(PlatformObjectLock::class)->enabled());
    }

    public function test_an_enabled_object_lock_asks_for_a_retention_until_after_the_retention_period_for_platform_invoices_only(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config([
            'invoicing.retention.platform_tenant_id' => $platformTenant,
            'invoicing.retention.object_lock.enabled' => true,
            'invoicing.retention.object_lock.mode' => 'GOVERNANCE',
        ]);
        $platform = $this->issuedInvoice($platformTenant, $platformManager);
        $other = $this->issuedInvoice($otherTenant, $otherManager);
        DB::table('invoicing_invoices')->where('id', $platform->id)->update(['invoice_date' => '2026-12-16']);
        $location = $this->app->make(InvoicePdfLocation::class);

        $options = $location->putOptions($platform->fresh());

        $this->assertSame('private', $options['visibility']);
        $this->assertSame('application/pdf', $options['params']['ContentType']);
        $this->assertSame('GOVERNANCE', $options['params']['ObjectLockMode']);
        $this->assertSame('2039-12-18', $options['params']['ObjectLockRetainUntilDate']->format('Y-m-d'));
        $this->assertSame(['visibility' => 'private', 'ContentType' => 'application/pdf'], $location->putOptions($other));

        $this->actAsTenant($platformTenant);
        $this->assertStringStartsWith('platform/invoices/', $this->app->make(InvoicePdfArchive::class)->store($platform->fresh(), self::PDF));
    }

    public function test_the_object_lock_parameters_are_sent_to_the_configured_pdf_disk(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config([
            'invoicing.pdf.disk' => 'files',
            'invoicing.retention.platform_tenant_id' => $platformTenant,
            'invoicing.retention.object_lock.enabled' => true,
            'invoicing.retention.object_lock.mode' => 'COMPLIANCE',
        ]);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['invoice_date' => '2026-12-16']);

        $writtenPath = '';
        $writtenContents = '';
        $writtenOptions = [];
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('exists')->andReturn(false, true);
        $disk->shouldReceive('put')->once()->withArgs(function (string $path, string $contents, array $options) use (&$writtenPath, &$writtenContents, &$writtenOptions): bool {
            [$writtenPath, $writtenContents, $writtenOptions] = [$path, $contents, $options];

            return true;
        })->andReturn(true);
        Storage::shouldReceive('disk')->with('files')->andReturn($disk);

        $this->actAsTenant($platformTenant);
        $path = $this->app->make(InvoicePdfArchive::class)->store($invoice->fresh(), self::PDF);

        $this->assertSame($path, $writtenPath);
        $this->assertStringStartsWith('platform/invoices/', $writtenPath);
        $this->assertSame(self::PDF, $writtenContents);
        $this->assertSame('COMPLIANCE', $writtenOptions['params']['ObjectLockMode'] ?? null);
        $this->assertSame('2039-12-18', $writtenOptions['params']['ObjectLockRetainUntilDate']->format('Y-m-d'));
        $this->assertSame('private', $writtenOptions['visibility'] ?? null);
    }

    public function test_the_retain_until_date_is_computed_in_utc_whatever_the_default_timezone_and_across_a_leap_day(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config([
            'invoicing.retention.platform_tenant_id' => $platformTenant,
            'invoicing.retention.object_lock.enabled' => true,
        ]);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);
        $location = $this->app->make(InvoicePdfLocation::class);
        $original = date_default_timezone_get();

        try {
            foreach (['Pacific/Auckland', 'America/Los_Angeles', 'UTC'] as $timezone) {
                date_default_timezone_set($timezone);

                DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['invoice_date' => '2026-12-16']);
                $retainUntil = $location->putOptions($invoice->fresh())['params']['ObjectLockRetainUntilDate'];

                $this->assertSame('2039-12-18T00:00:00+00:00', $retainUntil->format('c'), $timezone);
                $this->assertSame('UTC', $retainUntil->getTimezone()->getName(), $timezone);

                DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['invoice_date' => '2024-02-29']);

                $this->assertSame('2037-03-03T00:00:00+00:00', $location->putOptions($invoice->fresh())['params']['ObjectLockRetainUntilDate']->format('c'), $timezone);
            }
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function test_the_retain_until_date_falls_back_to_the_creation_date_without_an_invoice_date(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config([
            'invoicing.retention.platform_tenant_id' => $platformTenant,
            'invoicing.retention.object_lock.enabled' => true,
        ]);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['invoice_date' => null, 'created_at' => '2026-12-31 23:30:00']);

        $retainUntil = $this->app->make(InvoicePdfLocation::class)->putOptions($invoice->fresh())['params']['ObjectLockRetainUntilDate'];

        $this->assertSame('2040-01-02T00:00:00+00:00', $retainUntil->format('c'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function platformTenantSettingsThatIdentifyNoTenant(): array
    {
        return [
            'text' => ['abc'],
            'zero' => ['0'],
            'a negative number' => ['-4'],
            'a number that is not a tenant' => ['99999999'],
        ];
    }

    #[DataProvider('platformTenantSettingsThatIdentifyNoTenant')]
    public function test_a_broken_platform_tenant_setting_does_not_stop_the_other_tenants_from_storing_their_pdfs(string $configured): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $configured]);
        $invoice = $this->issuedInvoice($tenantId, $manager);

        $path = $this->app->make(InvoicePdfArchive::class)->store($invoice, self::PDF);

        $this->assertSame(sprintf('tenants/%d/invoices/%d/%s.pdf', $tenantId, $invoice->id, hash('sha256', self::PDF)), $path);
        $this->assertSame(self::PDF, $this->app->make(InvoicePdfArchive::class)->contents($invoice->fresh()));
    }

    public function test_a_broken_platform_tenant_setting_that_still_names_the_tenant_stops_only_that_tenants_pdf(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => '0'.$platformTenant]);
        $platform = $this->issuedInvoice($platformTenant, $platformManager);
        $other = $this->issuedInvoice($otherTenant, $otherManager);

        $this->actAsTenant($otherTenant);
        $this->assertStringStartsWith('tenants/', $this->app->make(InvoicePdfArchive::class)->store($other, self::PDF));

        $this->actAsTenant($platformTenant);

        try {
            $this->app->make(InvoicePdfArchive::class)->store($platform, self::PDF);
            $this->fail('The platform PDF must not be stored with a broken platform tenant setting.');
        } catch (InvalidPlatformRetention) {
            $this->assertNull($platform->fresh()->pdf_path);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidObjectLockSettings(): array
    {
        return [
            'a switch that is not a boolean' => [['enabled' => 'yes'], PlatformObjectLock::INVALID_SWITCH],
            'a missing switch' => [['enabled' => null], PlatformObjectLock::INVALID_SWITCH],
            'an unknown mode' => [['enabled' => true, 'mode' => 'WORM'], PlatformObjectLock::INVALID_MODE],
            'a lower case mode' => [['enabled' => true, 'mode' => 'compliance'], PlatformObjectLock::INVALID_MODE],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidObjectLockSettings')]
    public function test_invalid_object_lock_settings_stop_the_platform_pdf_from_being_stored(array $settings, string $problem): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config([
            'invoicing.retention.platform_tenant_id' => $platformTenant,
            'invoicing.retention.object_lock' => ['enabled' => false, 'mode' => 'COMPLIANCE', ...$settings],
        ]);
        $invoice = $this->issuedInvoice($platformTenant, $platformManager);

        $this->assertSame($problem, $this->app->make(PlatformObjectLock::class)->problem());

        try {
            $this->app->make(InvoicePdfArchive::class)->store($invoice, self::PDF);
            $this->fail('The platform PDF must not be stored with invalid object lock settings.');
        } catch (InvalidPlatformRetention) {
            Storage::disk('s3')->assertDirectoryEmpty('platform');
            $this->assertNull($invoice->fresh()->pdf_path);
        }
    }

    public function test_an_enabled_object_lock_without_a_platform_tenant_is_a_problem(): void
    {
        config(['invoicing.retention.object_lock.enabled' => true]);

        $this->assertSame(PlatformObjectLock::WITHOUT_PLATFORM_TENANT, $this->app->make(PlatformObjectLock::class)->problem());
    }

    private function issuedInvoice(int $tenantId, User $manager): Invoice
    {
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $id = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        return Invoice::withoutTenantScope()->findOrFail($id);
    }
}
