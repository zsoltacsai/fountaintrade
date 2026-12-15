<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TenantAccessTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->enableFeature('core.invitations');
        $this->enableFeature('core.notifications');
        $this->enableFeature('billing.enforcement');
        $this->tenant = Tenant::create(['name' => 'Alpha Store', 'settings' => ['locale' => 'en']]);
        $this->grantPlan($this->tenant);
    }

    private function access(): TenantAccess
    {
        return $this->app->make(TenantAccess::class);
    }

    public function test_the_default_mode_is_full_and_changes_are_recorded_once(): void
    {
        $this->assertSame(TenantAccessMode::Full, $this->access()->mode($this->tenant->id));

        $this->assertFalse($this->access()->set($this->tenant->id, TenantAccessMode::Full, 'test'));
        $this->assertTrue($this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test', 7));
        $this->assertFalse($this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test', 7));
        $this->assertSame(TenantAccessMode::ReadOnly, $this->access()->mode($this->tenant->id));

        $audit = DB::table('core_audit_logs')->where('action', 'tenant.access_mode.changed')->sole();
        $this->assertSame($this->tenant->id, (int) $audit->tenant_id);
        $this->assertSame(7, (int) $audit->actor_id);
    }

    public function test_a_read_only_workspace_can_read_but_not_change_anything(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actAsTenant($this->tenant);
        $this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test');

        $this->actingAs($owner)->getJson(route('core.members.index'))->assertOk();

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), ['email' => 'new@example.com', 'role' => 'manager'])
            ->assertForbidden()
            ->assertJsonPath('code', 'billing_read_only')
            ->assertJsonPath('message', __('core::tenancy.read_only'));

        $this->assertSame(0, DB::table('core_tenant_invitations')->count());
    }

    public function test_the_mode_is_not_enforced_while_the_enforcement_flag_is_off(): void
    {
        $this->disableFeature('billing.enforcement');
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actAsTenant($this->tenant);
        $this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test');

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), ['email' => 'new@example.com', 'role' => 'manager'])
            ->assertCreated();

        $this->enableFeature('billing.enforcement');

        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), ['email' => 'again@example.com', 'role' => 'manager'])
            ->assertForbidden();
    }

    public function test_the_workspace_picker_and_notifications_stay_usable_in_read_only_mode(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actAsTenant($this->tenant);
        $this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test');

        $this->actingAs($owner)->post(route('core.notifications.read-all'))->assertRedirect();
        $this->actingAs($owner)->post(route('core.tenants.switch', ['tenant' => $this->tenant->id]))->assertRedirect();
    }

    public function test_restoring_full_mode_lifts_the_block_and_other_workspaces_are_unaffected(): void
    {
        $other = Tenant::create(['name' => 'Beta Store', 'settings' => ['locale' => 'en']]);
        $this->grantPlan($other);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $otherOwner = $this->memberWithRole($other, SystemRole::Owner);
        $this->access()->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test');

        $this->actAsTenant($other);
        $this->actingAs($otherOwner)
            ->postJson(route('core.invitations.store'), ['email' => 'new@example.com', 'role' => 'manager'])
            ->assertCreated();

        $this->access()->set($this->tenant->id, TenantAccessMode::Full, 'billing:test');
        $this->actAsTenant($this->tenant);
        $this->actingAs($owner)
            ->postJson(route('core.invitations.store'), ['email' => 'again@example.com', 'role' => 'manager'])
            ->assertCreated();
    }

    public function test_the_owners_of_a_workspace_are_listed_without_other_roles_or_other_workspaces(): void
    {
        $other = Tenant::create(['name' => 'Beta Store', 'settings' => ['locale' => 'en']]);
        $this->grantPlan($other);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->memberWithRole($this->tenant, SystemRole::Manager);
        $this->memberWithRole($other, SystemRole::Owner);

        $owners = $this->app->make(TenantOwners::class)->of($this->tenant->id);

        $this->assertSame([$owner->id], array_map(static fn ($user): int => $user->id, $owners));
    }
}
