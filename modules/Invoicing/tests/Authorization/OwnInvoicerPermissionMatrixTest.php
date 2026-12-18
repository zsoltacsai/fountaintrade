<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class OwnInvoicerPermissionMatrixTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, SystemRole, bool}>
     */
    public static function cells(): iterable
    {
        $matrix = [
            'invoicing.invoices.issue' => [true, true, false, false],
            'invoicing.invoices.send' => [true, true, false, false],
            'invoicing.tax-reporting.view' => [true, true, false, true],
            'invoicing.own.manage' => [true, false, false, false],
            'invoicing.nav-credentials.manage' => [true, false, false, false],
            'invoicing.incoming-invoices.view' => [true, true, false, true],
            'invoicing.incoming-invoices.sync' => [true, true, false, false],
        ];

        foreach ($matrix as $permission => $allowed) {
            foreach ([SystemRole::Owner, SystemRole::Manager, SystemRole::Cashier, SystemRole::Accountant] as $index => $role) {
                yield "{$permission} {$role->value}" => [$permission, $role, $allowed[$index]];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_new_permission_cell_holds(string $permission, SystemRole $role, bool $allowed): void
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);

        $this->assertSame($allowed, $this->app->make(TenantPermissions::class)->allows($user, $permission));
    }

    public function test_a_holder_of_manage_without_the_issue_permission_cannot_issue_reconcile_modify_or_storno(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $created = $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload());
        $created->assertCreated();
        $invoiceId = (int) $created->json('invoice.id');

        $issue = (int) DB::table('core_permissions')->where('name', 'invoicing.invoices.issue')->value('id');
        DB::table('core_role_has_permissions')
            ->whereIn('role_id', DB::table('core_roles')->where('name', SystemRole::Manager->value)->whereNull('tenant_id')->pluck('id'))
            ->where('permission_id', $issue)
            ->delete();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app->make(TenantPermissions::class)->forget();

        $this->actingAs($manager)->postJson(route('invoicing.issue', $invoiceId))->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.reconcile', $invoiceId))->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.modification', $invoiceId), $this->invoicePayload())->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.storno', $invoiceId))->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated();
    }

    public function test_the_migration_grants_issue_and_send_only_to_custom_roles_that_hold_manage(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Owner);

        $manage = (int) DB::table('core_permissions')->where('name', 'invoicing.invoices.manage')->value('id');
        $view = (int) DB::table('core_permissions')->where('name', 'invoicing.invoices.view')->value('id');
        $roleWithManage = $this->customRole($tenantId, 'Billing clerk');
        $roleWithViewOnly = $this->customRole($tenantId, 'Reader');
        DB::table('core_role_has_permissions')->insert([
            ['permission_id' => $manage, 'role_id' => $roleWithManage],
            ['permission_id' => $view, 'role_id' => $roleWithViewOnly],
        ]);
        DB::table('core_permissions')->whereIn('name', ['invoicing.invoices.issue', 'invoicing.invoices.send'])->delete();

        $migration = require database_path('../modules/Core/database/migrations/2026_12_26_110000_grant_invoice_issue_and_send_to_custom_roles.php');
        $migration->up();
        $migration->up();

        $names = static fn (int $roleId): array => DB::table('core_role_has_permissions')
            ->join('core_permissions', 'core_permissions.id', '=', 'core_role_has_permissions.permission_id')
            ->where('core_role_has_permissions.role_id', $roleId)
            ->orderBy('core_permissions.name')
            ->pluck('core_permissions.name')
            ->all();

        $this->assertSame(['invoicing.invoices.issue', 'invoicing.invoices.manage', 'invoicing.invoices.send'], $names($roleWithManage));
        $this->assertSame(['invoicing.invoices.view'], $names($roleWithViewOnly));
    }

    public function test_the_list_page_passes_each_right_separately_to_the_ui(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('canManage', true)
            ->where('canIssue', true)
            ->where('canSend', true));

        $this->revokeFromManager('invoicing.invoices.manage');

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('canManage', false)
            ->where('canIssue', true)
            ->where('canSend', true));

        $this->revokeFromManager('invoicing.invoices.issue');
        $this->revokeFromManager('invoicing.invoices.send');

        $this->actingAs($manager)->get(route('invoicing.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('canManage', false)
            ->where('canIssue', false)
            ->where('canSend', false));
    }

    public function test_a_holder_of_issue_without_manage_can_still_issue_over_http(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $created = $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload());
        $created->assertCreated();
        $invoiceId = (int) $created->json('invoice.id');

        $this->revokeFromManager('invoicing.invoices.manage');

        $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($manager)->postJson(route('invoicing.issue', $invoiceId))->getStatusCode());
    }

    private function revokeFromManager(string $permission): void
    {
        $permissionId = (int) DB::table('core_permissions')->where('name', $permission)->value('id');
        DB::table('core_role_has_permissions')
            ->whereIn('role_id', DB::table('core_roles')->where('name', SystemRole::Manager->value)->whereNull('tenant_id')->pluck('id'))
            ->where('permission_id', $permissionId)
            ->delete();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app->make(TenantPermissions::class)->forget();
    }

    private function customRole(int $tenantId, string $name): int
    {
        return (int) DB::table('core_roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'guard_name' => TenantPermissions::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
