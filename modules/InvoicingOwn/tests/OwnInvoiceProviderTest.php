<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->activate($owner->id);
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
        $this->activate($owner->id);
        $this->assertContains('own', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }

    public function test_preflight_needs_the_switch_the_activation_and_a_ready_profile(): void
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->activate($owner->id);
        $provider = $this->app->make(OwnInvoiceProvider::class);
        $invoice = $this->invoiceData('HU');
        $credentials = new InvoiceProviderCredentials('own', []);

        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));

        config(['invoicing-own.issuance_enabled' => true]);
        $this->assertTrue($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));
        $this->assertFalse($provider->isLocallyReady($this->invoiceData('DE'), InvoiceOperation::Issue, null, $credentials));
        $this->assertFalse($provider->isLocallyReady($this->invoiceData(null), InvoiceOperation::Issue, null, $credentials));
    }

    private function activate(int $actorId): void
    {
        $this->app->make(OwnInvoicerActivation::class)->activate($actorId, $this->allDeclarations(), null, null);
    }
}
