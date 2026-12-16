<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Modules\ModuleManager;
use FountainTrade\ReceiptData\Providers\ReceiptDataServiceProvider;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ReceiptDataModuleTest extends TestCase
{
    use InteractsWithReceiptDataTenants;
    use RefreshDatabase;

    public function test_the_module_is_discovered_with_the_pos_and_invoicing_contracts(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('receipt-data');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $module->version);
        $this->assertSame(['core' => '^2.0', 'invoicing' => '^2.0', 'pos' => '^2.0'], $module->requires);
        $this->assertSame([ReceiptDataServiceProvider::class], $module->providers);
        $this->assertArrayHasKey('receipt-data.enyugta', $module->features);
    }

    public function test_e_receipt_settings_are_available_only_for_hungarian_tenants(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        [$tenantId, $manager] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('receipt-data.settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('receipt-data/Settings'));

        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'US']);

        $this->actingAs($manager)
            ->get(route('receipt-data.settings'))
            ->assertNotFound();

        $this->actingAs($manager)
            ->post(route('receipt-data.settings.test-connection'))
            ->assertNotFound();

        $this->actingAs($manager)
            ->post(route('receipt-data.settings.reference-data'))
            ->assertNotFound();

        $this->actingAs($manager)
            ->post(route('receipt-data.settings.register-software'))
            ->assertNotFound();
    }

    public function test_every_receipt_data_route_and_the_invoicing_link_are_hidden_while_the_enyugta_flag_is_off(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('receipt-data.settings'))->assertNotFound();

        foreach (['test-connection', 'reference-data', 'vat-mappings', 'register-software'] as $action) {
            $this->actingAs($manager)->post(route('receipt-data.settings.'.$action))->assertNotFound();
        }

        $this->actingAs($manager)
            ->get(route('invoicing.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('receiptDataSettingsUrl', null));

        $this->enableFeature('receipt-data.enyugta');

        $this->actingAs($manager)->get(route('receipt-data.settings'))->assertOk();
        $this->actingAs($manager)
            ->get(route('invoicing.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('receiptDataSettingsUrl', route('receipt-data.settings')));
    }

    public function test_every_nav_sandbox_route_is_rate_limited(): void
    {
        $limited = [
            'receipt-data.settings.test-connection',
            'receipt-data.settings.reference-data',
            'receipt-data.settings.vat-mappings',
            'receipt-data.settings.vat-mappings.delete',
            'receipt-data.settings.register-software',
            'receipt-data.submissions.store',
            'receipt-data.submissions.retry',
            'invoicing.nav-incoming.settings.test-connection',
        ];

        foreach ($limited as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, $name);
            $this->assertContains('throttle:nav-sandbox', $route->gatherMiddleware(), $name);
        }
    }

    public function test_the_connection_test_is_throttled_after_ten_requests_a_minute(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        [$tenantId, $manager] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($manager)->post(route('receipt-data.settings.test-connection'))->assertRedirect();
        }

        $this->actingAs($manager)
            ->post(route('receipt-data.settings.test-connection'))
            ->assertStatus(429);
    }
}
