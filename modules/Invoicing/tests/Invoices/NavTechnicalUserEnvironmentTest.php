<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NavTechnicalUserEnvironmentTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const array TEST_SET = [
        'login' => 'test-login',
        'password' => 'test-password-1',
        'tax_number' => '12345678',
        'signing_key' => 'test-signing-key',
        'exchange_key' => 'testexchangekey1',
    ];

    private const array PRODUCTION_SET = [
        'login' => 'prod-login',
        'password' => 'prod-password-1',
        'tax_number' => '12345678',
        'signing_key' => 'prod-signing-key',
        'exchange_key' => 'prodexchangekey1',
    ];

    public function test_the_test_and_the_production_credentials_are_stored_apart_and_never_returned_for_each_other(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $directory = $this->directory();

        $this->assertNull($directory->credentials(NavEnvironment::Production));

        $directory->save(self::TEST_SET);

        $this->assertNull($directory->credentials(NavEnvironment::Production));
        $this->assertSame('test-login', $this->secret(NavEnvironment::Test, 'login'));

        $directory->save(self::PRODUCTION_SET, NavEnvironment::Production);

        $this->assertSame('test-password-1', $this->secret(NavEnvironment::Test, 'password'));
        $this->assertSame('prod-login', $this->secret(NavEnvironment::Production, 'login'));
        $this->assertSame('prod-signing-key', $this->secret(NavEnvironment::Production, 'signing_key'));
        $this->assertSame(1, DB::table('invoicing_nav_technical_user_settings')->count());
        $this->assertSame(1, DB::table('invoicing_nav_production_credentials')->count());
    }

    public function test_a_stored_test_set_stays_readable_with_unchanged_content_and_no_rotation_dates(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $directory = $this->directory();
        $directory->save(self::TEST_SET);
        DB::table('invoicing_nav_technical_user_settings')->update(['credentials_changed_at' => null, 'credentials_verified_at' => null]);

        $this->assertTrue($this->configured());
        $this->assertSame('test-password-1', $this->secret(NavEnvironment::Test, 'password'));
        $this->assertNull($this->dates(NavEnvironment::Test)[0]);
        $this->assertNull($this->dates(NavEnvironment::Test)[1]);
        $this->assertNull($directory->rotation(NavEnvironment::Production));
    }

    public function test_a_change_stamps_the_rotation_date_and_an_unchanged_save_does_not(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $directory = $this->directory();

        CarbonImmutable::setTestNow('2026-12-26 10:00:00');
        $directory->save(self::PRODUCTION_SET, NavEnvironment::Production);
        $this->assertSame('2026-12-26 10:00:00', $this->dates(NavEnvironment::Production)[0]);
        $this->assertNull($this->dates(NavEnvironment::Production)[1]);

        CarbonImmutable::setTestNow('2026-12-27 10:00:00');
        $directory->save(self::PRODUCTION_SET, NavEnvironment::Production);

        $this->assertSame('2026-12-26 10:00:00', $this->dates(NavEnvironment::Production)[0]);

        $directory->markVerified(NavEnvironment::Production);

        $this->assertSame('2026-12-27 10:00:00', $this->dates(NavEnvironment::Production)[1]);
        $this->assertNull($directory->rotation(NavEnvironment::Test));

        $directory->save(['password' => 'prod-rotated-9'], NavEnvironment::Production);

        $this->assertSame('2026-12-27 10:00:00', $this->dates(NavEnvironment::Production)[0]);

        CarbonImmutable::setTestNow();
    }

    public function test_the_change_audit_names_the_environment_and_never_holds_a_value(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $this->directory()->save(self::PRODUCTION_SET, NavEnvironment::Production);
        $this->directory()->save(self::TEST_SET);

        $rows = DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->orderBy('id')->get();

        $this->assertCount(2, $rows);
        $this->assertSame('production', json_decode((string) $rows[0]->context, true, 16, JSON_THROW_ON_ERROR)['environment']);
        $this->assertSame('test', json_decode((string) $rows[1]->context, true, 16, JSON_THROW_ON_ERROR)['environment']);

        foreach ([...self::PRODUCTION_SET, ...self::TEST_SET] as $secret) {
            $this->assertStringNotContainsString($secret, (string) json_encode($rows->all()));
        }
    }

    public function test_one_tenant_cannot_read_the_production_set_of_another(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantA);
        $this->actingAs($managerA);
        $this->directory()->save(self::PRODUCTION_SET, NavEnvironment::Production);

        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);

        $this->assertNull($this->directory()->credentials(NavEnvironment::Production));
        $this->assertNull($this->directory()->rotation(NavEnvironment::Production));
    }

    private function secret(NavEnvironment $environment, string $name): ?string
    {
        $credentials = $this->directory()->credentials($environment);

        return $credentials === null ? null : $credentials->secret($name);
    }

    private function configured(): bool
    {
        $credentials = $this->directory()->credentials();

        return $credentials !== null && $credentials->configured();
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function dates(NavEnvironment $environment): array
    {
        $rotation = $this->directory()->rotation($environment);

        if ($rotation === null) {
            return [null, null];
        }

        return [
            $rotation->changedAt === null ? null : $rotation->changedAt->format('Y-m-d H:i:s'),
            $rotation->verifiedAt === null ? null : $rotation->verifiedAt->format('Y-m-d H:i:s'),
        ];
    }

    private function directory(): NavTechnicalUserSettingsDirectory
    {
        return $this->app->make(NavTechnicalUserSettingsDirectory::class);
    }
}
