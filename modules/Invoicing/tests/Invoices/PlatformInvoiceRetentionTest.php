<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Invoices\InvalidPlatformRetention;
use FountainTrade\Invoicing\Invoices\PlatformInvoiceRetention;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Privacy\ExpiredInvoiceAnonymizer;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PlatformInvoiceRetentionTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_the_platform_tenant_is_not_configured_by_default(): void
    {
        $retention = $this->app->make(PlatformInvoiceRetention::class);

        $this->assertNull($retention->platformTenantId());
        $this->assertFalse($retention->appliesTo(1));
        $this->assertSame(13, $retention->years());
    }

    /**
     * @return array<string, array{mixed, ?int}>
     */
    public static function platformTenantSettings(): array
    {
        return [
            'an integer' => [7, 7],
            'a numeric string' => ['7', 7],
            'null' => [null, null],
        ];
    }

    #[DataProvider('platformTenantSettings')]
    public function test_only_a_positive_integer_identifies_the_platform_tenant(mixed $configured, ?int $expected): void
    {
        config(['invoicing.retention.platform_tenant_id' => $configured]);

        $this->assertSame($expected, $this->app->make(PlatformInvoiceRetention::class)->platformTenantId());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSettings(): array
    {
        return [
            'zero years' => [['platform_years' => 0], PlatformInvoiceRetention::INVALID_YEARS],
            'negative years' => [['platform_years' => -2], PlatformInvoiceRetention::INVALID_YEARS],
            'years that are not a number' => [['platform_years' => 'thirteen'], PlatformInvoiceRetention::INVALID_YEARS],
            'empty years' => [['platform_years' => ''], PlatformInvoiceRetention::INVALID_YEARS],
            'a fractional number of years' => [['platform_years' => '13.5'], PlatformInvoiceRetention::INVALID_YEARS],
            'missing years' => [['platform_years' => null], PlatformInvoiceRetention::INVALID_YEARS],
            'a tenant id of zero' => [['platform_tenant_id' => 0], PlatformInvoiceRetention::INVALID_TENANT],
            'a negative tenant id' => [['platform_tenant_id' => '-4'], PlatformInvoiceRetention::INVALID_TENANT],
            'a tenant id that is not a number' => [['platform_tenant_id' => 'abc'], PlatformInvoiceRetention::INVALID_TENANT],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidSettings')]
    public function test_a_given_but_invalid_setting_is_a_problem_and_never_replaced_by_the_default(array $settings, string $problem): void
    {
        config(['invoicing.retention' => [...config('invoicing.retention'), ...$settings]]);
        $retention = $this->app->make(PlatformInvoiceRetention::class);

        $this->assertSame($problem, $retention->problem());

        $this->expectException(InvalidPlatformRetention::class);
        $retention->years();
    }

    public function test_the_default_applies_only_when_the_years_are_not_given_at_all_and_numeric_strings_are_accepted(): void
    {
        $this->assertNull($this->app->make(PlatformInvoiceRetention::class)->problem());

        config(['invoicing.retention.platform_years' => '13']);

        $this->assertSame(13, $this->app->make(PlatformInvoiceRetention::class)->years());

        config(['invoicing.retention.platform_years' => 15]);
        $now = CarbonImmutable::parse('2026-12-16 10:00:00');

        $this->assertSame('2011-12-16', $this->app->make(PlatformInvoiceRetention::class)->expiredBefore($now)->toDateString());
    }

    public function test_the_buyer_snapshot_of_a_platform_invoice_is_kept_for_thirteen_years_while_other_tenants_follow_the_accounting_period(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $ids = [
            'platform_young' => $this->draftDated($platformTenant, $platformManager, 10),
            'platform_old' => $this->draftDated($platformTenant, $platformManager, 14),
            'other_young' => $this->draftDated($otherTenant, $otherManager, 10),
            'other_old' => $this->draftDated($otherTenant, $otherManager, 14),
        ];
        $cutoff = CarbonImmutable::now()->subYears(8)->startOfYear();
        $anonymizer = $this->app->make(ExpiredInvoiceAnonymizer::class);

        $this->assertSame(1, $anonymizer->anonymizeBefore($platformTenant, $cutoff)->anonymized);
        $this->assertSame(2, $anonymizer->anonymizeBefore($otherTenant, $cutoff)->anonymized);

        $names = Invoice::withoutTenantScope()->whereIn('id', $ids)->pluck('buyer_name', 'id')->all();

        $this->assertSame('Kiss Anna', $names[$ids['platform_young']]);
        $this->assertSame(ExpiredInvoiceAnonymizer::MARKER, $names[$ids['platform_old']]);
        $this->assertSame(ExpiredInvoiceAnonymizer::MARKER, $names[$ids['other_young']]);
        $this->assertSame(ExpiredInvoiceAnonymizer::MARKER, $names[$ids['other_old']]);
    }

    public function test_the_anonymizer_refuses_to_run_with_invalid_settings(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $old = $this->draftDated($tenantId, $manager, 14);
        config(['invoicing.retention.platform_years' => 0]);

        try {
            $this->app->make(ExpiredInvoiceAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::now()->subYears(8)->startOfYear());
            $this->fail('The anonymizer must not run with invalid retention settings.');
        } catch (InvalidPlatformRetention) {
            $this->assertSame('Kiss Anna', Invoice::withoutTenantScope()->findOrFail($old)->buyer_name);
        }
    }

    public function test_every_tenant_follows_the_accounting_period_without_a_configured_platform_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $young = $this->draftDated($tenantId, $manager, 10);

        $this->app->make(ExpiredInvoiceAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::now()->subYears(8)->startOfYear());

        $this->assertSame(ExpiredInvoiceAnonymizer::MARKER, Invoice::withoutTenantScope()->findOrFail($young)->buyer_name);
    }

    private function draftDated(int $tenantId, mixed $manager, int $yearsAgo): int
    {
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $id = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');
        DB::table('invoicing_invoices')->where('id', $id)->update(['invoice_date' => CarbonImmutable::now()->subYears($yearsAgo)->toDateString()]);

        return $id;
    }
}
