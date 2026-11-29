<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class AuditTenantActivityTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->enableFeature('core.invitations');
        $this->enableFeature('core.tenant-settings');
        $this->tenant = Tenant::create(['name' => 'Alpha Store', 'settings' => ['locale' => 'hu']]);
    }

    public function test_a_role_change_is_recorded_with_the_actor_and_the_subject(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $target = User::factory()->create();
        $this->joinTenant($this->tenant, $target, SystemRole::Cashier);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->putJson(route('core.members.role.update', ['member' => $target->id]), ['role' => 'manager'])
            ->assertOk();

        $row = $this->auditRow('role.assigned');

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('user', $row['subject_type']);
        $this->assertSame((string) $target->id, $row['subject_id']);

        $context = $this->auditContext($row);
        $this->assertSame('manager', $context['role']);
    }

    public function test_a_tenant_switch_is_recorded(): void
    {
        $other = Tenant::create(['name' => 'Beta Store']);
        $user = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $this->joinTenant($other, $user, SystemRole::Manager);

        $this->actingAs($user);

        $this->postJson(route('core.tenants.switch', ['tenant' => $other->id]))
            ->assertOk()
            ->assertJsonPath('tenant.id', $other->id);

        $row = $this->auditRow('tenant.switched');

        $this->assertSame($other->id, (int) $row['tenant_id']);
        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame('tenant', $row['subject_type']);
        $this->assertSame((string) $other->id, $row['subject_id']);
        $this->assertFalse($this->auditContext($row)['automatic']);
    }

    public function test_an_invitation_is_recorded(): void
    {
        Mail::fake();

        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->postJson(route('core.invitations.store'), ['email' => 'new-member@example.test', 'role' => 'cashier'])
            ->assertCreated();

        $row = $this->auditRow('tenant.invitation.created');

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('tenant_invitation', $row['subject_type']);
        $this->assertSame('cashier', $this->auditContext($row)['role']);
        $this->assertStringNotContainsString('new-member@example.test', (string) $row['context']);
    }

    public function test_plan_and_module_entitlement_changes_are_recorded(): void
    {
        $entitlements = $this->app->make(Entitlements::class);

        $entitlements->assignPlanForTenant($this->tenant->id, 'business', actor: 'admin@test');
        $entitlements->enableModuleForTenant($this->tenant->id, 'inventory', 'admin@test');

        $plan = $this->auditRow('plan.changed');
        $this->assertSame($this->tenant->id, (int) $plan['tenant_id']);
        $this->assertSame('business', $this->auditContext($plan)['new_plan']);

        $module = $this->auditRow('tenant.module.changed');
        $this->assertSame('inventory', $module['subject_id']);
        $this->assertSame('system', $module['actor_type']);
    }

    public function test_a_feature_flag_change_is_recorded(): void
    {
        $this->app->make(ManagesFeatureFlags::class)->set(
            'core.members',
            FeatureScope::tenant($this->tenant->id),
            true,
            new FeatureChangeOrigin('test', 'phpunit'),
        );

        $row = $this->auditRow('feature_flag.changed');

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame('feature_flag', $row['subject_type']);
        $this->assertSame('core.members', $row['subject_id']);
        $this->assertTrue($this->auditContext($row)['current']);
    }

    public function test_a_tenant_settings_update_is_recorded(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->patchJson(route('core.tenant-settings.update'), ['name' => 'Renamed Store', 'locale' => 'en'])
            ->assertOk();

        $row = $this->auditRow('tenant.settings.updated');
        $context = $this->auditContext($row);

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('Alpha Store', $context['previous_name']);
        $this->assertSame('Renamed Store', $context['name']);
        $this->assertSame('hu', $context['previous_locale']);
        $this->assertSame('en', $context['locale']);
    }

    public function test_custom_role_changes_are_recorded(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $roles = $this->app->make(CustomRoleService::class);

        $role = $this->asTenant(fn (): Role => $roles->create($owner, 'Stock keeper', []));
        $this->asTenant(fn (): Role => $roles->update($owner, $role, 'Stock manager', []));
        $this->asTenant(function () use ($roles, $owner, $role): void {
            $roles->delete($owner, $role);
        });

        $created = $this->auditRow('role.created');
        $this->assertSame('Stock keeper', $this->auditContext($created)['name']);

        $updated = $this->auditRow('role.updated');
        $this->assertSame('Stock keeper', $this->auditContext($updated)['previous_name']);
        $this->assertSame('Stock manager', $this->auditContext($updated)['name']);

        $deleted = $this->auditRow('role.deleted');
        $this->assertSame('Stock manager', $this->auditContext($deleted)['name']);
    }

    public function test_tenant_creation_records_an_audit_entry_and_sends_the_welcome_notification(): void
    {
        $owner = User::factory()->create(['locale' => 'hu']);
        $tenant = Tenant::create(['name' => 'Gamma Store']);

        Event::dispatch(new TenantCreated(
            tenantId: $tenant->id,
            userId: $owner->id,
            countryCode: 'HU',
            occurredAt: CarbonImmutable::now(),
        ));

        $row = $this->auditRow('tenant.created');
        $this->assertSame($tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);

        $notification = DB::table('core_notifications')->where('notifiable_id', $owner->id)->first();
        $this->assertNotNull($notification);
        $this->assertSame($tenant->id, (int) $notification->tenant_id);
        $this->assertSame(TenantWelcomeNotification::class, $notification->type);

        $data = json_decode((string) $notification->data, true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame('Üdv a FountainTrade-ben', $data['title'] ?? null);
        $this->assertSame('Gamma Store', $data['tenant'] ?? null);
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function asTenant(Closure $callback): mixed
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($this->tenant->id, $callback);
    }
}
