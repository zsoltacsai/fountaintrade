<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceProviderSettingsTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    public function test_a_manager_can_select_a_provider_without_exposing_or_storing_plaintext_credentials(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $secret = 'fake-api-secret-1234';

        $this->actingAs($manager)
            ->putJson(route('invoicing.provider.select'), [
                'provider_code' => 'fake',
                'credentials' => ['api_key' => $secret],
            ])
            ->assertOk()
            ->assertJsonPath('active_provider', 'fake')
            ->assertJsonPath('configured_providers.0', 'fake')
            ->assertJsonMissing(['api_key' => $secret]);

        $this->actingAs($manager)
            ->putJson(route('invoicing.provider.select'), ['provider_code' => 'fake'])
            ->assertOk()
            ->assertJsonMissing(['api_key' => $secret]);

        $encrypted = DB::table('invoicing_provider_settings')->where('tenant_id', $tenantId)->value('credentials_by_provider');
        $this->assertIsString($encrypted);
        $this->assertStringNotContainsString($secret, $encrypted);
        $credentials = $this->app->make(InvoiceProviderSettingsDirectory::class)->credentialsFor('fake');

        $this->assertInstanceOf(InvoiceProviderCredentials::class, $credentials);
        $this->assertSame($secret, $credentials->secret('api_key'));
        $this->assertSame(['provider_code' => 'fake', 'configured' => true], $credentials->jsonSerialize());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.provider.selected',
            'tenant_id' => $tenantId,
            'actor_id' => $manager->id,
            'subject_id' => 'fake',
        ]);

        $this->expectException(\LogicException::class);
        serialize($credentials);
    }

    public function test_provider_credentials_and_selection_are_tenant_isolated(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->putJson(route('invoicing.provider.select'), [
            'provider_code' => 'fake',
            'credentials' => ['api_key' => 'tenant-b-api-secret'],
        ])->assertOk();

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)
            ->getJson(route('invoicing.provider'))
            ->assertOk()
            ->assertJsonPath('active_provider', null)
            ->assertJsonPath('configured_providers', []);
    }

    public function test_an_accountant_cannot_manage_provider_settings(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)
            ->getJson(route('invoicing.provider'))
            ->assertForbidden();

        $this->actingAs($accountant)
            ->putJson(route('invoicing.provider.select'), ['provider_code' => 'fake'])
            ->assertForbidden();
    }

    public function test_unavailable_providers_and_invalid_credentials_are_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->putJson(route('invoicing.provider.select'), [
                'provider_code' => 'unregistered',
                'credentials' => ['api_key' => 'fake-api-secret-1234'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('provider_code');

        $this->actingAs($manager)
            ->putJson(route('invoicing.provider.select'), [
                'provider_code' => 'fake',
                'credentials' => ['api_key' => 'short'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credentials.api_key');

        $this->actingAs($manager)
            ->putJson(route('invoicing.provider.select'), [
                'provider_code' => 'fake',
                'credentials' => ['api_key' => 'fake-api-secret-1234', 'unexpected' => 'value'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credentials');
    }
}
