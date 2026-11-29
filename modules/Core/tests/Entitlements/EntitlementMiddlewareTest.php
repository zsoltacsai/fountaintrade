<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements;

use App\Models\User;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class EntitlementMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.loyalty-preview');

        Route::middleware(['web', 'auth', 'entitlement:loyalty'])->get('/_test/entitlement/loyalty', fn (): array => ['module' => 'loyalty']);
        Route::middleware(['web', 'auth', 'entitlement:pos,loyalty'])->get('/_test/entitlement/both', fn (): array => ['modules' => ['pos', 'loyalty']]);
        Route::middleware(['web', 'auth', 'entitlement:core.custom-roles'])->get('/_test/entitlement/custom-roles', fn (): array => ['feature' => 'custom-roles']);
        Route::middleware(['web', 'feature:core.loyalty-preview', 'auth', 'entitlement:loyalty'])->get('/_test/entitlement/flagged', fn (): array => ['ok' => true]);
        Route::middleware(['web', 'auth'])->post('/_test/entitlement/limit-check', function (Entitlements $entitlements): array {
            $entitlements->assertWithinLimit('locations', 2);

            return ['ok' => true];
        });

        $this->app->make('router')->getRoutes()->refreshNameLookups();
    }

    public function test_unentitled_module_returns_403_and_entitled_module_returns_200(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::create(['name' => 'Middleware Store']);
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Start);
        $context->set($tenant->id);

        $this->actingAs($user)->getJson('/_test/entitlement/loyalty')->assertForbidden();
        $this->actingAs($user)->getJson('/_test/entitlement/both')->assertForbidden();
        $this->actingAs($user)->getJson('/_test/entitlement/custom-roles')->assertForbidden();

        $entitlements->enableModuleForTenant($tenant->id, 'loyalty');

        $this->actingAs($user)->getJson('/_test/entitlement/loyalty')->assertOk()->assertExactJson(['module' => 'loyalty']);
        $this->actingAs($user)->getJson('/_test/entitlement/both')->assertOk();

        $entitlements->disableModuleForTenant($tenant->id, 'loyalty');

        $this->actingAs($user)->getJson('/_test/entitlement/loyalty')->assertForbidden();
    }

    public function test_missing_tenant_context_returns_404_instead_of_500_and_guest_redirects_to_login(): void
    {
        $user = User::factory()->create();

        $this->get('/_test/entitlement/loyalty')->assertRedirect('/login');
        $this->actingAs($user)->getJson('/_test/entitlement/loyalty')->assertNotFound();
    }

    public function test_feature_flag_and_entitlement_are_evaluated_independently(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::create(['name' => 'Flagged Store']);
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Business);
        $context->set($tenant->id);

        $this->actingAs($user)->getJson('/_test/entitlement/flagged')->assertNotFound();

        $this->enableFeature('core.loyalty-preview');

        $this->actingAs($user)->getJson('/_test/entitlement/flagged')->assertOk()->assertExactJson(['ok' => true]);

        $entitlements->disableModuleForTenant($tenant->id, 'loyalty');

        $this->actingAs($user)->getJson('/_test/entitlement/flagged')->assertForbidden();
    }

    public function test_assert_within_limit_renders_structured_403_json_in_http_requests(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::create(['name' => 'Limit HTTP Store']);
        $entitlements = $this->app->make(Entitlements::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Start);
        $context->set($tenant->id);

        $this->actingAs($user)
            ->postJson('/_test/entitlement/limit-check')
            ->assertForbidden()
            ->assertJsonPath('error', 'limit_exceeded')
            ->assertJsonPath('limit_key', 'locations')
            ->assertJsonPath('limit', 1)
            ->assertJsonPath('current_count', 2);
    }
}
