<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class OwnInvoiceProviderTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_provider_is_not_registered_while_the_issuance_switch_is_off(): void
    {
        $this->assertFalse(config('invoicing-own.issuance_enabled'));
        $this->assertArrayNotHasKey('own', config('invoicing.providers'));
        $this->assertNotContains('own', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }

    public function test_the_provider_describes_itself_and_rejects_every_operation(): void
    {
        $this->useProfiles();
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $provider = $this->app->make(OwnInvoiceProvider::class);
        $credentials = new InvoiceProviderCredentials('own', []);

        $this->assertSame('own', $provider->code());
        $this->assertSame([], $provider->configurationRules());
        $this->assertFalse($provider->isAsync());
        $this->assertNull($provider->fetchPdf('1', $credentials));

        foreach (InvoiceOperation::cases() as $operation) {
            $this->assertFalse($provider->supportsOperation($operation));
        }

        $this->expectException(InvoiceProviderRejected::class);
        $provider->enqueue($this->invoiceData(), InvoiceOperation::Issue, 'key');
    }

    public function test_it_is_available_only_for_an_activated_tenant_with_the_flag_and_a_profile(): void
    {
        $this->useProfiles();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $provider = $this->app->make(OwnInvoiceProvider::class);

        $this->assertFalse($provider->isAvailableForCurrentTenant());

        $this->enableFeature('invoicing-own.provider');
        $this->assertFalse($provider->isAvailableForCurrentTenant());

        $this->activate($owner);
        $this->assertTrue($provider->isAvailableForCurrentTenant());
        $this->assertTrue($provider->testConnection(new InvoiceProviderCredentials('own', [])));

        $this->disableFeature('invoicing-own.provider');
        $this->assertFalse($provider->isAvailableForCurrentTenant());
        $this->assertFalse($provider->testConnection(new InvoiceProviderCredentials('own', [])));
    }

    public function test_the_registry_hides_an_unavailable_provider_and_selection_is_refused(): void
    {
        $this->useProfiles();
        config(['invoicing.providers.own' => OwnInvoiceProvider::class]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $registry = $this->app->make(InvoiceProviderRegistry::class);
        $this->assertNotContains('own', $registry->availableCodes());
        $this->actingAs($owner)->putJson(route('invoicing.provider.select'), ['provider_code' => 'own'])
            ->assertUnprocessable()->assertJsonValidationErrors('provider_code');

        $this->enableFeature('invoicing-own.provider');
        $this->activate($owner);
        $this->assertContains('own', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }

    public function test_preflight_needs_the_switch_the_activation_and_a_ready_profile(): void
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->activate($owner);
        $provider = $this->app->make(OwnInvoiceProvider::class);
        $invoice = $this->invoiceData('HU');
        $credentials = new InvoiceProviderCredentials('own', []);

        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));

        config(['invoicing-own.issuance_enabled' => true]);
        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));
        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Issue));

        $this->openSeries($owner);
        $this->assertTrue($provider->supportsOperation(InvoiceOperation::Issue));
        $this->assertTrue($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));
        $this->assertFalse($provider->isLocallyReady($this->invoiceData('DE'), InvoiceOperation::Issue, null, $credentials));
        $this->assertFalse($provider->isLocallyReady($this->invoiceData(null), InvoiceOperation::Issue, null, $credentials));
    }

    public function test_in_production_a_draft_declarations_version_makes_the_provider_unavailable_and_unselectable(): void
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        config(['invoicing.providers.own' => OwnInvoiceProvider::class, 'invoicing-own.issuance_enabled' => true]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->activate($owner);
        $provider = $this->app->make(OwnInvoiceProvider::class);
        $this->assertTrue($provider->isAvailableForCurrentTenant());

        config(['app.env' => 'production']);

        $this->assertFalse($provider->isAvailableForCurrentTenant());
        $this->assertFalse($provider->isLocallyReady($this->invoiceData('HU'), InvoiceOperation::Issue, null, new InvoiceProviderCredentials('own', [])));
        $this->assertNotContains('own', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
        $this->actingAs($owner)->putJson(route('invoicing.provider.select'), ['provider_code' => 'own'])
            ->assertUnprocessable()->assertJsonValidationErrors('provider_code');

        config(['invoicing-own.declarations_version' => '2026-12-14-draft', 'invoicing-own.approved_declarations_versions' => ['2026-12-14-draft']]);
        $this->assertFalse($provider->isAvailableForCurrentTenant());
    }

    public function test_in_production_an_activation_under_an_approved_version_is_selectable_but_a_later_version_change_is_not(): void
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        config(['app.env' => 'production']);
        config(['invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10']]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->activate($owner);
        $provider = $this->app->make(OwnInvoiceProvider::class);

        $this->assertTrue($provider->isAvailableForCurrentTenant());

        config(['invoicing-own.approved_declarations_versions' => []]);
        $this->assertFalse($provider->isAvailableForCurrentTenant());
    }

    private function openSeries(User $owner): void
    {
        Artisan::call('ft:plans:seed');
        $this->app->make(Entitlements::class)->assignPlanForTenant((int) $this->app->make(TenantContext::class)->currentTenantId(), 'business');
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'FT', null, (int) now('Europe/Budapest')->format('Y'), null);
    }

    private function activate(User $owner): void
    {
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
    }
}
