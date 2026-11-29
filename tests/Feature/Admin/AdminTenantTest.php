<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AdminTenantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com']]);

        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->tenant = Tenant::create(['name' => 'Corner Shop']);

        Plan::query()->create([
            'slug' => 'start',
            'name_hu' => 'Start',
            'name_en' => 'Start',
            'description_hu' => 'Kezdő csomag',
            'description_en' => 'Starter plan',
            'is_public' => true,
            'sort_order' => 1,
            'prices' => ['HUF' => 399000],
            'default_limits' => ['users' => 2],
            'default_modules' => ['core'],
            'default_features' => [],
            'included_addons' => [],
        ]);
    }

    public function test_the_tenant_list_shows_every_tenant(): void
    {
        Tenant::create(['name' => 'Second Shop']);

        $this->actingAs($this->admin)
            ->get('/admin/tenants')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/tenants/Index')
                ->has('tenants.data', 2)
                ->where('tenants.data.1.name', 'Second Shop'),
            );
    }

    public function test_the_tenant_list_can_be_filtered_and_searched(): void
    {
        Tenant::create(['name' => 'Second Shop', 'status' => TenantStatus::Suspended]);

        $this->actingAs($this->admin)
            ->get('/admin/tenants?search=second')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('tenants.data', 1));

        $this->actingAs($this->admin)
            ->get('/admin/tenants?status=suspended')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('tenants.data', 1));
    }

    public function test_the_tenant_detail_page_shows_the_tenant(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/tenants/'.$this->tenant->id)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/tenants/Show')
                ->where('tenant.name', 'Corner Shop')
                ->has('plans')
                ->has('modules.installed'),
            );
    }

    public function test_the_admin_can_suspend_a_tenant_and_the_change_is_audited(): void
    {
        $this->actingAs($this->admin)
            ->patch('/admin/tenants/'.$this->tenant->id.'/status', ['status' => 'suspended'])
            ->assertRedirect();

        $this->assertSame(TenantStatus::Suspended, $this->tenant->fresh()->status);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'platform.tenant.status_changed')->count());
    }

    public function test_the_status_requires_a_known_value(): void
    {
        $this->actingAs($this->admin)
            ->patch('/admin/tenants/'.$this->tenant->id.'/status', ['status' => 'nope'])
            ->assertSessionHasErrors('status');

        $this->assertSame(TenantStatus::Active, $this->tenant->fresh()->status);
    }

    public function test_the_admin_can_assign_a_plan(): void
    {
        $this->actingAs($this->admin)
            ->patch('/admin/tenants/'.$this->tenant->id.'/plan', ['plan' => 'start'])
            ->assertRedirect();

        $entitlement = TenantEntitlement::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();

        $this->assertNotNull($entitlement);
        $this->assertSame('start', $entitlement->plan->slug);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'plan.changed')->count());
    }

    public function test_the_admin_can_disable_a_module_and_reset_it(): void
    {
        $this->actingAs($this->admin)
            ->put('/admin/tenants/'.$this->tenant->id.'/modules', ['modules' => ['core' => false]])
            ->assertRedirect();

        $override = TenantModule::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('module', 'core')->first();

        $this->assertNotNull($override);
        $this->assertFalse($override->enabled);

        $this->actingAs($this->admin)
            ->delete('/admin/tenants/'.$this->tenant->id.'/modules')
            ->assertRedirect();

        $this->assertSame(0, TenantModule::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
    }
}
