<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class NavIncomingSettingsTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_a_manager_can_save_nav_credentials_without_exposing_or_storing_plaintext_secrets(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $credentials = [
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password-123',
            'signing_key' => 'sandbox-signing-key-123456',
            'exchange_key' => '1234567890123456',
        ];

        $this->actingAs($manager)
            ->put(route('invoicing.nav-incoming.settings.save'), $credentials)
            ->assertRedirect();

        $stored = DB::table('invoicing_nav_technical_user_settings')->where('tenant_id', $tenantId)->value('credentials');

        $this->assertIsString($stored);
        $this->assertStringNotContainsString('sandbox-password-123', $stored);
        $this->assertStringNotContainsString('sandbox-signing-key-123456', $stored);
        $this->assertStringNotContainsString('1234567890123456', $stored);
        $this->assertSame($credentials['password'], $this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials()?->secret('password'));

        $this->actingAs($manager)
            ->get(route('invoicing.nav-incoming.settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('invoicing/nav-incoming/Settings')
                ->where('configured', true)
                ->missing('credentials')
                ->missing('password')
                ->missing('signing_key')
                ->missing('exchange_key'));
    }

    public function test_blank_secret_fields_preserve_the_saved_credentials(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $directory = $this->app->make(NavTechnicalUserSettingsDirectory::class);
        $directory->save([
            'login' => 'sandbox-user',
            'tax_number' => '12345678',
            'password' => 'sandbox-password-123',
            'signing_key' => 'sandbox-signing-key-123456',
            'exchange_key' => '1234567890123456',
        ]);

        $this->actingAs($manager)
            ->put(route('invoicing.nav-incoming.settings.save'), [
                'login' => '',
                'tax_number' => '',
                'password' => '',
                'signing_key' => '',
                'exchange_key' => '',
            ])
            ->assertRedirect();

        $savedCredentials = $directory->credentials();
        $this->assertNotNull($savedCredentials);
        $this->assertSame('sandbox-password-123', $savedCredentials->secret('password'));
        $this->assertSame('1234567890123456', $savedCredentials->secret('exchange_key'));
    }

    public function test_saving_credentials_is_audited_with_field_names_only(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $credentials = [
            'login' => 'audit-sandbox-user',
            'tax_number' => '87654321',
            'password' => 'audit-sandbox-password',
            'signing_key' => 'audit-sandbox-signing-key',
            'exchange_key' => 'auditexchangek16',
        ];

        $this->actingAs($manager)->put(route('invoicing.nav-incoming.settings.save'), $credentials)->assertRedirect();

        $row = (array) DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->first();
        $this->assertSame($tenantId, (int) $row['tenant_id']);
        $this->assertSame($manager->id, (int) $row['actor_id']);
        $this->assertSame(['login', 'password', 'tax_number', 'signing_key', 'exchange_key'], json_decode((string) $row['context'], true, 16, JSON_THROW_ON_ERROR)['set']);

        $this->actingAs($manager)->put(route('invoicing.nav-incoming.settings.save'), [
            'login' => '', 'tax_number' => '', 'password' => '', 'signing_key' => '', 'exchange_key' => '',
        ])->assertRedirect();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->count());

        $this->actingAs($manager)->put(route('invoicing.nav-incoming.settings.save'), [
            'login' => '', 'tax_number' => '', 'password' => 'audit-rotated-password', 'signing_key' => '', 'exchange_key' => '',
        ])->assertRedirect();

        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->count());
        $changed = DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->orderByDesc('id')->value('context');
        $this->assertSame(['password'], json_decode((string) $changed, true, 16, JSON_THROW_ON_ERROR)['changed']);

        $audit = json_encode(DB::table('core_audit_logs')->get()->all(), JSON_THROW_ON_ERROR);

        foreach ([...array_values($credentials), 'audit-rotated-password'] as $value) {
            $this->assertStringNotContainsString($value, $audit);
        }
    }

    public function test_the_displayed_sandbox_url_comes_from_the_configured_target(): void
    {
        config(['invoicing-nav-incoming.sandbox_url' => 'https://sandbox.example.test/invoiceService/v3/tokenExchange']);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('invoicing.nav-incoming.settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sandboxUrl', 'https://sandbox.example.test/invoiceService/v3'));
    }
}
