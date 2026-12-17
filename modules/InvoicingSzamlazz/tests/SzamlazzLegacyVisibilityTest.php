<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Tests;

use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\InvoicingSzamlazz\Providers\SzamlazzInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SzamlazzLegacyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.providers.szamlazz' => SzamlazzInvoiceProvider::class]);
    }

    public function test_the_provider_is_offered_before_the_launch(): void
    {
        $this->assertTrue($this->app->make(LegacyProviderPolicy::class)->selectable('szamlazz'));
        $this->assertContains('szamlazz', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }

    public function test_after_the_launch_the_provider_is_no_longer_offered_or_selectable(): void
    {
        $this->enableFeature('invoicing.own-invoicer-live');

        $this->assertTrue($this->app->make(LegacyProviderPolicy::class)->isLegacy('szamlazz'));
        $this->assertFalse($this->app->make(LegacyProviderPolicy::class)->selectable('szamlazz'));
        $this->assertNotContains('szamlazz', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }

    public function test_the_platform_override_makes_it_visible_again(): void
    {
        $this->enableFeature('invoicing.own-invoicer-live');
        $this->enableFeature('invoicing.legacy-providers-visible', FeatureScope::platform());

        $this->assertTrue($this->app->make(LegacyProviderPolicy::class)->selectable('szamlazz'));
        $this->assertContains('szamlazz', $this->app->make(InvoiceProviderRegistry::class)->availableCodes());
    }
}
