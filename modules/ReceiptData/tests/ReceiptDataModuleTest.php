<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Modules\ModuleManager;
use FountainTrade\ReceiptData\Providers\ReceiptDataServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class ReceiptDataModuleTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_the_module_is_discovered_with_the_pos_and_invoicing_contracts(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('receipt-data');

        $this->assertSame('2.0.0', $module->version);
        $this->assertSame(['core' => '^2.0', 'invoicing' => '^2.0', 'pos' => '^2.0'], $module->requires);
        $this->assertSame([ReceiptDataServiceProvider::class], $module->providers);
        $this->assertArrayHasKey('receipt-data.enyugta', $module->features);
    }

    public function test_e_receipt_settings_are_available_only_for_hungarian_tenants(): void
    {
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
}
