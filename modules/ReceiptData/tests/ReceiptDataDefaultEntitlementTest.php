<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Entitlements\EntitlementCache;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReceiptDataDefaultEntitlementTest extends TestCase
{
    use InteractsWithReceiptDataTenants;
    use RefreshDatabase;

    public function test_every_seeded_plan_includes_the_receipt_data_module(): void
    {
        foreach (PlanSeeder::plans() as $plan) {
            $this->assertContains('receipt-data', $plan['default_modules'], $plan['slug']);
        }

        foreach (PlanSlug::cases() as $slug) {
            $this->assertContains('receipt-data', json_decode((string) DB::table('core_plans')->where('slug', $slug->value)->value('default_modules'), true, flags: JSON_THROW_ON_ERROR), $slug->value);
        }
    }

    public function test_a_new_tenant_on_any_plan_reaches_the_receipt_data_endpoints(): void
    {
        $this->enableFeature('receipt-data.enyugta');

        foreach (PlanSlug::cases() as $slug) {
            [$tenantId, $owner] = $this->tenantWithoutDefaults();
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $slug);
            $this->actAsTenant($tenantId);

            $this->actingAs($owner)->get(route('receipt-data.settings'))->assertOk();
        }
    }

    public function test_the_backfill_gives_the_module_to_existing_plans_and_is_repeatable(): void
    {
        $this->enableFeature('receipt-data.enyugta');
        [$tenantId, $owner] = $this->tenantWithoutDefaults();
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Business);
        $this->actAsTenant($tenantId);

        foreach (DB::table('core_plans')->get(['id', 'default_modules']) as $plan) {
            $modules = array_values(array_diff(json_decode((string) $plan->default_modules, true, flags: JSON_THROW_ON_ERROR), ['receipt-data']));
            DB::table('core_plans')->where('id', $plan->id)->update(['default_modules' => json_encode($modules, JSON_THROW_ON_ERROR)]);
        }

        $this->app->make(EntitlementCache::class)->forgetCatalog();
        $this->actingAs($owner)->get(route('receipt-data.settings'))->assertForbidden();

        $migration = require dirname(__DIR__, 2).'/Core/database/migrations/2026_12_31_130000_add_receipt_data_to_core_plan_modules.php';
        $migration->up();
        $migration->up();
        $this->app->make(EntitlementCache::class)->forgetCatalog();

        foreach (DB::table('core_plans')->pluck('default_modules') as $encoded) {
            $modules = json_decode((string) $encoded, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(1, count(array_keys($modules, 'receipt-data', true)));
        }

        $this->actingAs($owner)->get(route('receipt-data.settings'))->assertOk();
    }

    public function test_the_default_environment_stays_sandbox_and_production_stays_off(): void
    {
        $this->assertFalse(config('receipt-data.production_enabled'));
        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->assertSame('sandbox', NavReceiptEndpoint::environment()->value);

        $this->enableFeature('receipt-data.enyugta');
        $this->enableFeature('receipt-data.enyugta-submission');

        $this->assertFalse(NavReceiptEndpoint::productionAllowed());
        $this->assertSame('sandbox', NavReceiptEndpoint::environment()->value);
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function tenantWithoutDefaults(): array
    {
        return $this->tenantWithMember(entitled: false);
    }
}
