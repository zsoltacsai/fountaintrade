<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_the_stored_profile_timezone_for_the_active_tenant(): void
    {
        $tenantId = $this->tenant('Berlin Shop');
        $this->profile($tenantId, 'Europe/Berlin');
        $this->app->make(ManagesTenantContext::class)->set($tenantId);

        $this->assertSame('Europe/Berlin', $this->timezones()->current());
        $this->assertSame('Europe/Berlin', $this->timezones()->forTenant($tenantId));
    }

    public function test_it_defaults_to_budapest_without_a_profile(): void
    {
        $tenantId = $this->tenant('No Profile');
        $this->app->make(ManagesTenantContext::class)->set($tenantId);

        $this->assertSame('Europe/Budapest', $this->timezones()->current());
        $this->assertSame(TenantTimezone::DEFAULT, $this->timezones()->forTenant($tenantId));
    }

    public function test_it_defaults_to_budapest_without_a_tenant_context(): void
    {
        $tenantId = $this->tenant('Detached');
        $this->profile($tenantId, 'America/New_York');
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame('Europe/Budapest', $this->timezones()->current());
    }

    #[DataProvider('invalidStoredValues')]
    public function test_it_defaults_to_budapest_for_an_invalid_stored_value(string $stored): void
    {
        $tenantId = $this->tenant('Broken Profile');
        $this->profile($tenantId, $stored);
        $this->app->make(ManagesTenantContext::class)->set($tenantId);

        $this->assertSame('Europe/Budapest', $this->timezones()->current());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidStoredValues(): array
    {
        return [
            'empty' => [''],
            'unknown zone' => ['Mars/Olympus_Mons'],
            'wrong case' => ['europe/budapest'],
            'fixed offset' => ['+02:00'],
            'garbage' => ['not a zone'],
        ];
    }

    #[DataProvider('validityCases')]
    public function test_it_validates_iana_identifiers(string $identifier, bool $expected): void
    {
        $this->assertSame($expected, $this->timezones()->isValid($identifier));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function validityCases(): array
    {
        return [
            'budapest' => ['Europe/Budapest', true],
            'new york' => ['America/New_York', true],
            'utc' => ['UTC', true],
            'empty' => ['', false],
            'wrong case' => ['europe/budapest', false],
            'unknown' => ['Europe/Nowhere', false],
            'offset' => ['+01:00', false],
        ];
    }

    public function test_tenants_resolve_their_own_timezone_and_never_the_others(): void
    {
        $budapest = $this->tenant('Budapest Shop');
        $tokyo = $this->tenant('Tokyo Shop');
        $this->profile($budapest, 'Europe/Budapest');
        $this->profile($tokyo, 'Asia/Tokyo');

        $context = $this->app->make(ManagesTenantContext::class);

        $context->set($budapest);
        $this->assertSame('Europe/Budapest', $this->timezones()->current());

        $context->set($tokyo);
        $this->assertSame('Asia/Tokyo', $this->timezones()->current());

        $this->assertSame('Europe/Budapest', $context->runAs($budapest, fn (): string => $this->timezones()->current()));
        $this->assertSame('Asia/Tokyo', $this->timezones()->forTenant($tokyo));
        $this->assertSame('Europe/Budapest', $this->timezones()->forTenant($budapest));
    }

    public function test_a_scoped_context_reset_between_jobs_never_leaks_the_previous_tenant_timezone(): void
    {
        $tokyo = $this->tenant('Tokyo Shop');
        $berlin = $this->tenant('Berlin Shop');
        $this->profile($tokyo, 'Asia/Tokyo');
        $this->profile($berlin, 'Europe/Berlin');

        $this->app->make(ManagesTenantContext::class)->set($tokyo);
        $this->assertSame('Asia/Tokyo', $this->app->make(TenantTimezone::class)->current());

        $this->app->forgetScopedInstances();
        $this->app->make(ManagesTenantContext::class)->set($berlin);

        $this->assertSame('Europe/Berlin', $this->app->make(TenantTimezone::class)->current());
    }

    public function test_budapest_display_follows_the_daylight_saving_transitions(): void
    {
        $tenantId = $this->tenant('Budapest Shop');
        $this->profile($tenantId, 'Europe/Budapest');
        $this->app->make(ManagesTenantContext::class)->set($tenantId);

        $timezone = $this->timezones()->current();
        $formatter = $this->app->make(IntlFormatter::class);
        $show = fn (string $utc): string => $formatter->formatDateTime(CarbonImmutable::parse($utc, 'UTC'), 'en', $timezone);

        $this->assertStringContainsString('2:00', $show('2026-07-01 00:00:00'));
        $this->assertStringContainsString('1:00', $show('2026-12-01 00:00:00'));

        $this->assertStringContainsString('1:30', $show('2026-03-29 00:30:00'));
        $this->assertStringContainsString('3:30', $show('2026-03-29 01:30:00'));

        $this->assertStringContainsString('2:30', $show('2026-10-25 00:30:00'));
        $this->assertStringContainsString('2:30', $show('2026-10-25 01:30:00'));
        $this->assertStringContainsString('3:30', $show('2026-10-25 02:30:00'));
    }

    public function test_a_late_utc_instant_falls_on_the_next_budapest_day(): void
    {
        $formatter = $this->app->make(IntlFormatter::class);
        $instant = CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC');

        $this->assertStringContainsString('Dec 31, 2026', $formatter->formatDateTime($instant, 'en', 'UTC'));
        $this->assertStringContainsString('Jan 1, 2027', $formatter->formatDateTime($instant, 'en', TenantTimezone::DEFAULT));
    }

    private function timezones(): TenantTimezone
    {
        return $this->app->make(TenantTimezone::class);
    }

    private function tenant(string $name): int
    {
        return (int) DB::table('tenants')->insertGetId([
            'name' => $name,
            'slug' => str_replace(' ', '-', strtolower($name)).'-'.bin2hex(random_bytes(3)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function profile(int $tenantId, string $timezone): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'owner@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => $timezone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
