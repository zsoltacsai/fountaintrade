<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditLogReader;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AuditLogPageTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    private bool $fresh = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.audit-log');
        $this->tenant = Tenant::create(['name' => 'Audit Store']);
        $this->actAsTenant($this->tenant);
    }

    public function test_the_owner_reads_the_tenant_log_newest_first_with_resolved_actor_names(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner, ['name' => 'Olivia Owner']);
        $this->record('role.assigned', $this->tenant, $owner, '2026-12-01 10:00:00', ['role' => 'cashier', 'user_id' => $owner->id]);
        $this->record('tenant.settings.updated', $this->tenant, $owner, '2026-12-02 10:00:00', ['changed_fields' => ['name']]);

        $this->actingAs($owner)
            ->getJson(route('core.audit.index'))
            ->assertOk()
            ->assertJsonPath('entries.0.action', 'tenant.settings.updated')
            ->assertJsonPath('entries.0.actor.name', 'Olivia Owner')
            ->assertJsonPath('entries.0.actor.kind', 'user')
            ->assertJsonPath('entries.1.action', 'role.assigned')
            ->assertJsonPath('entries.1.details.0.key', 'role')
            ->assertJsonPath('entries.1.details.1.key', 'user')
            ->assertJsonPath('entries.1.details.1.value', 'Olivia Owner')
            ->assertJsonPath('has_more', false);
    }

    public function test_the_page_renders_the_filters_and_the_members_for_the_actor_filter(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner, ['name' => 'Olivia Owner']);
        $this->memberWithRole($this->tenant, SystemRole::Cashier, ['name' => 'Carl Cashier']);
        $outsider = User::factory()->create(['name' => 'Olga Outsider']);
        $this->record('role.created', $this->tenant, $owner, '2026-12-02 09:00:00');

        $this->actingAs($owner)
            ->get(route('core.audit.index', ['action' => 'role.created']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/AuditLog')
                ->where('filters.action', 'role.created')
                ->where('actions', ['role.created'])
                ->where('retentionDays', 365)
                ->has('entries', 1)
                ->has('members', 2)
                ->where('members.0.name', 'Carl Cashier')
                ->missing('members.2'));

        $this->actingAs($owner)->get(route('core.audit.index'))->assertDontSee($outsider->name);
    }

    public function test_entries_filter_by_action_actor_and_tenant_local_dates(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $this->record('role.created', $this->tenant, $owner, '2026-11-30 12:00:00');
        $this->record('role.updated', $this->tenant, $cashier, '2026-12-01 23:30:00');
        $this->record('role.deleted', $this->tenant, $owner, '2026-12-03 12:00:00');

        $this->actingAs($owner);

        $this->getJson(route('core.audit.index', ['action' => 'role.updated']))
            ->assertOk()
            ->assertJsonCount(1, 'entries');
        $this->getJson(route('core.audit.index', ['actor' => $cashier->id]))
            ->assertJsonPath('entries.0.action', 'role.updated')
            ->assertJsonCount(1, 'entries');

        $this->getJson(route('core.audit.index', ['from' => '2026-12-02', 'to' => '2026-12-02']))
            ->assertOk()
            ->assertJsonPath('entries.0.action', 'role.updated')
            ->assertJsonCount(1, 'entries');

        $this->getJson(route('core.audit.index', ['from' => '2026-12-03']))
            ->assertJsonPath('entries.0.action', 'role.deleted')
            ->assertJsonCount(1, 'entries');
    }

    public function test_the_day_filter_follows_the_tenant_day_across_the_autumn_clock_change(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->record('role.created', $this->tenant, $owner, '2026-10-24 21:30:00');
        $this->record('role.updated', $this->tenant, $owner, '2026-10-24 22:30:00');
        $this->record('role.deleted', $this->tenant, $owner, '2026-10-25 22:30:00');
        $this->record('role.assigned', $this->tenant, $owner, '2026-10-25 23:30:00');

        $this->actingAs($owner)
            ->getJson(route('core.audit.index', ['from' => '2026-10-25', 'to' => '2026-10-25']))
            ->assertOk()
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.action', 'role.deleted')
            ->assertJsonPath('entries.1.action', 'role.updated');
    }

    public function test_the_log_is_paginated_with_a_next_page_indicator(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        for ($index = 1; $index <= 27; $index++) {
            $this->record('role.created', $this->tenant, $owner, CarbonImmutable::parse('2026-12-01 08:00:00')->addMinutes($index)->format('Y-m-d H:i:s'));
        }

        $this->actingAs($owner);

        $this->getJson(route('core.audit.index'))
            ->assertJsonCount(25, 'entries')
            ->assertJsonPath('has_more', true);
        $this->getJson(route('core.audit.index', ['page' => 2]))
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('page', 2)
            ->assertJsonPath('has_more', false);
        $this->getJson(route('core.audit.index', ['page' => 3]))
            ->assertJsonCount(0, 'entries');
    }

    public function test_other_tenants_and_platform_level_rows_never_show(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $this->record('role.created', $this->tenant, $owner, '2026-12-01 10:00:00');
        $this->record('role.deleted', $foreign, $owner, '2026-12-01 11:00:00');
        $this->recordPlatformLevel('auth.failed', '2026-12-01 12:00:00');

        $response = $this->actingAs($owner)->getJson(route('core.audit.index'))->assertOk();

        $response->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.action', 'role.created');
        $this->assertSame(['role.created'], $this->app->make(AuditLogReader::class)->actions());
        $this->assertStringNotContainsString('Foreign Store', (string) $response->getContent());
    }

    public function test_personal_data_in_the_stored_rows_is_not_sent_to_the_browser(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->startFresh();
        $this->app->make(AuditLog::class)->record(new AuditEntry(
            action: 'customers.customer.updated',
            tenantId: $this->tenant->id,
            actorId: $owner->id,
            subjectType: 'customer',
            subjectId: 7,
            context: [
                'customer_id' => 7,
                'name' => 'Secret Customer Kft.',
                'buyer_name' => 'Secret Buyer',
                'email_hash' => 'abc123hash',
                'actor' => 'admin@example.test',
                'reason' => 'free text reason',
                'reference' => 'private cash reference',
                'currency' => 'HUF',
            ],
            ip: '203.0.113.9',
            userAgent: 'Mozilla/5.0 Secret Browser',
        ));

        $response = $this->actingAs($owner)->getJson(route('core.audit.index'))->assertOk();
        $body = (string) $response->getContent();

        foreach (['Secret Customer', 'Secret Buyer', 'abc123hash', 'admin@example.test', 'free text reason', 'private cash reference', '203.0.113.9', 'Secret Browser', 'user_agent', '"ip"'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }

        $response->assertJsonPath('entries.0.details.0.key', 'currency')->assertJsonCount(1, 'entries.0.details');

        $this->actingAs($owner)->get(route('core.audit.index'))
            ->assertInertia(fn (Assert $page) => $page->where('entries.0.subject_type', 'customer')->where('entries.0.subject_id', '7'));
    }

    public function test_a_role_change_entry_shows_its_name_and_permissions_and_a_system_actor_has_no_name(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->record('role.created', $this->tenant, $owner, '2026-12-01 10:00:00', ['name' => 'Stock keeper', 'permissions' => ['core.members.view']]);
        $this->startFresh();
        $this->app->make(AuditLog::class)->record(new AuditEntry(
            action: 'plan.changed',
            tenantId: $this->tenant->id,
            actorType: 'system',
            context: ['new_plan' => 'premium', 'actor' => 'platform-admin@example.test'],
            occurredAt: CarbonImmutable::parse('2026-12-02 10:00:00'),
        ));

        $response = $this->actingAs($owner)->getJson(route('core.audit.index'))->assertOk();

        $response->assertJsonPath('entries.0.actor.kind', 'system')
            ->assertJsonPath('entries.0.actor.name', null)
            ->assertJsonPath('entries.0.details.0.value', 'premium')
            ->assertJsonPath('entries.1.details.0.key', 'name')
            ->assertJsonPath('entries.1.details.0.value', 'Stock keeper')
            ->assertJsonPath('entries.1.details.1.value', ['core.members.view']);
        $this->assertStringNotContainsString('platform-admin@example.test', (string) $response->getContent());
    }

    public function test_a_former_member_actor_is_not_named(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $former = User::factory()->create(['name' => 'Fiona Former']);
        $this->record('role.created', $this->tenant, $former, '2026-12-01 10:00:00');

        $response = $this->actingAs($owner)->getJson(route('core.audit.index'))->assertOk();

        $response->assertJsonPath('entries.0.actor.kind', 'user')->assertJsonPath('entries.0.actor.name', null);
        $this->assertStringNotContainsString('Fiona Former', (string) $response->getContent());
    }

    public function test_only_members_holding_the_audit_permission_may_read_the_log(): void
    {
        $this->grantCustomRoles($this->tenant);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);
        $accountant = $this->memberWithRole($this->tenant, SystemRole::Accountant);
        $this->app->make(ManagesTenantContext::class)->runAs(
            $this->tenant->id,
            fn () => $this->app->make(CustomRoleService::class)->create($owner, 'Auditor', ['core.audit.view']),
        );
        $auditor = $this->memberWithRole($this->tenant, 'Auditor');

        foreach ([$manager, $cashier, $accountant] as $denied) {
            $this->actingAs($denied)->getJson(route('core.audit.index'))->assertForbidden();
            $this->actingAs($denied)->get(route('core.audit.index'))->assertForbidden();
        }

        $this->actingAs($auditor)->getJson(route('core.audit.index'))->assertOk();
        $this->actingAs($owner)->getJson(route('core.audit.index'))->assertOk();
    }

    public function test_the_page_is_gone_while_the_flag_is_off_and_for_guests(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.audit-log');

        $this->actingAs($owner)->getJson(route('core.audit.index'))->assertNotFound();

        $this->enableFeature('core.audit-log');
        $this->app['auth']->forgetGuards();

        $this->getJson(route('core.audit.index'))->assertUnauthorized();
    }

    public function test_invalid_filters_are_rejected_and_no_export_exists(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);

        foreach ([['action' => 'DROP TABLE'], ['actor' => 'abc'], ['from' => 'yesterday'], ['from' => '2026-12-05', 'to' => '2026-12-01'], ['page' => 0], ['page' => 99999]] as $query) {
            $this->getJson(route('core.audit.index', $query))->assertUnprocessable();
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'core.audit.')) {
                $this->assertSame('core.audit.index', $route->getName());
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    private function startFresh(): void
    {
        if (! $this->fresh) {
            DB::table('core_audit_logs')->delete();
            $this->fresh = true;
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, Tenant $tenant, User $actor, string $at, array $context = []): void
    {
        $this->startFresh();

        $this->app->make(AuditLog::class)->record(new AuditEntry(
            action: $action,
            tenantId: $tenant->id,
            actorId: $actor->id,
            subjectType: 'role',
            subjectId: 1,
            context: $context,
            occurredAt: CarbonImmutable::parse($at),
        ));
    }

    private function recordPlatformLevel(string $action, string $at): void
    {
        $this->startFresh();

        DB::table('core_audit_logs')->insert([
            'tenant_id' => null,
            'action' => $action,
            'context' => '{}',
            'occurred_at' => $at,
            'created_at' => $at,
        ]);
    }
}
