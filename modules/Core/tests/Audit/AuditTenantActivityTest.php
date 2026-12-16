<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Mail\TenantInvitationMail;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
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
        $this->grantPlan($this->tenant);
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
        $this->grantPlan($other);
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

    public function test_resending_an_invitation_records_the_replaced_and_the_new_invitation(): void
    {
        Mail::fake();

        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->postJson(route('core.invitations.store'), ['email' => 'Resend@Example.test', 'role' => 'cashier'])->assertCreated();
        $first = TenantInvitation::query()->where('email', 'resend@example.test')->firstOrFail();
        $firstToken = $this->invitationToken('resend@example.test');
        $this->assertNoAuditRow('tenant.invitation.resent');

        $this->postJson(route('core.invitations.store'), ['email' => 'resend@example.test', 'role' => 'manager'])->assertCreated();
        $second = TenantInvitation::query()->where('email', 'resend@example.test')->firstOrFail();
        $secondToken = $this->invitationToken('resend@example.test');
        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($firstToken, $secondToken);

        $row = $this->auditRow('tenant.invitation.resent');
        $context = $this->auditContext($row);

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('tenant_invitation', $row['subject_type']);
        $this->assertSame((string) $second->id, $row['subject_id']);
        $this->assertSame([$first->id], $context['replaced_invitation_ids']);
        $this->assertSame($second->id, $context['invitation_id']);
        $this->assertSame($owner->id, $context['resent_by']);
        $this->assertSame('manager', $context['role']);
        $this->assertSame(hash('sha256', 'resend@example.test'), $context['email_hash']);
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'tenant.invitation.created')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.invitation.resent')->count());
        $this->assertAuditLogHoldsNoInvitationSecrets(['resend@example.test', 'Resend@Example.test', $firstToken, $secondToken, $second->token_hash]);
    }

    public function test_revoking_an_invitation_records_who_revoked_which_invitation(): void
    {
        Mail::fake();

        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->postJson(route('core.invitations.store'), ['email' => 'revoked@example.test', 'role' => 'cashier'])->assertCreated();
        $invitation = TenantInvitation::query()->where('email', 'revoked@example.test')->firstOrFail();
        $token = $this->invitationToken('revoked@example.test');

        $this->deleteJson(route('core.invitations.destroy', ['invitation' => $invitation->id]))->assertOk();

        $row = $this->auditRow('tenant.invitation.revoked');
        $context = $this->auditContext($row);

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame('tenant_invitation', $row['subject_type']);
        $this->assertSame((string) $invitation->id, $row['subject_id']);
        $this->assertSame($owner->id, $context['revoked_by']);
        $this->assertSame(hash('sha256', 'revoked@example.test'), $context['email_hash']);
        $this->assertAuditLogHoldsNoInvitationSecrets(['revoked@example.test', $token, $invitation->token_hash]);
    }

    public function test_an_invitation_is_audited_even_when_the_mail_cannot_be_sent(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

        try {
            $this->app->make(TenantInvitationService::class)->create($owner, 'unsent@example.test', 'cashier');
            $this->fail('The mail failure must surface.');
        } catch (RuntimeException $exception) {
            $this->assertSame('smtp down', $exception->getMessage());
        }

        $row = $this->auditRow('tenant.invitation.created');

        $this->assertSame($this->tenant->id, (int) $row['tenant_id']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertStringNotContainsString('unsent@example.test', (string) $row['context']);
    }

    public function test_invitation_secrets_do_not_reach_the_log_file_when_the_audit_fails(): void
    {
        Mail::fake();

        $logFile = storage_path('logs/invitation-audit-test-'.uniqid().'.log');
        config(['logging.channels.single.path' => $logFile, 'logging.channels.stack.channels' => ['single']]);
        Log::forgetChannel('stack');
        Log::forgetChannel('single');

        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        $this->app->instance(AuditLog::class, new class implements AuditLog
        {
            public function record(AuditEntry $entry): void
            {
                throw new RuntimeException(json_encode($entry, JSON_THROW_ON_ERROR));
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return [];
            }
        });

        try {
            $this->postJson(route('core.invitations.store'), ['email' => 'Logged@Example.test', 'role' => 'cashier'])->assertCreated();
            $firstToken = $this->invitationToken('logged@example.test');
            $this->postJson(route('core.invitations.store'), ['email' => 'logged@example.test', 'role' => 'cashier'])->assertCreated();
            $secondToken = $this->invitationToken('logged@example.test');
            $invitationId = TenantInvitation::query()->where('email', 'logged@example.test')->value('id');
            $this->deleteJson(route('core.invitations.destroy', ['invitation' => $invitationId]))->assertOk();

            $log = File::get($logFile);

            $this->assertStringContainsString('audit.event_failed', $log);

            foreach ([$firstToken, $secondToken, 'logged@example.test', 'Logged@Example.test', hash('sha256', $secondToken)] as $secret) {
                $this->assertStringNotContainsString($secret, $log);
            }
        } finally {
            File::delete($logFile);
        }
    }

    public function test_invitation_audit_entries_belong_to_the_inviting_tenant_only(): void
    {
        Mail::fake();

        $other = Tenant::create(['name' => 'Beta Store']);

        $this->grantPlan($other);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $audit = $this->app->make(AuditLog::class);

        $this->actingAs($owner);
        $this->actAsTenant($this->tenant);

        foreach (['cashier', 'manager'] as $role) {
            $this->postJson(route('core.invitations.store'), ['email' => 'isolated@example.test', 'role' => $role])->assertCreated();
        }

        $invitationId = TenantInvitation::query()->where('email', 'isolated@example.test')->value('id');
        $this->deleteJson(route('core.invitations.destroy', ['invitation' => $invitationId]))->assertOk();

        $actions = static fn (int $tenantId): array => array_map(static fn ($record): string => $record->action, $audit->recent($tenantId));

        foreach (['tenant.invitation.created', 'tenant.invitation.resent', 'tenant.invitation.revoked'] as $action) {
            $this->assertContains($action, $actions($this->tenant->id));
            $this->assertNotContains($action, $actions($other->id));
        }

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'tenant.invitation.%')->where('tenant_id', '!=', $this->tenant->id)->count());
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
        $this->grantCustomRoles($this->tenant);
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
        $this->grantPlan($tenant);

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
        $this->assertSame('Üdv a Vendolumban', $data['title'] ?? null);
        $this->assertSame('Gamma Store', $data['tenant'] ?? null);
    }

    private function invitationToken(string $email): string
    {
        $mails = Mail::sent(TenantInvitationMail::class, static fn (TenantInvitationMail $mail): bool => $mail->hasTo($email));
        $mail = $mails->last();

        $this->assertInstanceOf(TenantInvitationMail::class, $mail);

        return basename((string) parse_url($mail->acceptUrl, PHP_URL_PATH));
    }

    /**
     * @param  list<string>  $secrets
     */
    private function assertAuditLogHoldsNoInvitationSecrets(array $secrets): void
    {
        $dump = json_encode(DB::table('core_audit_logs')->get()->all(), JSON_THROW_ON_ERROR);

        foreach ($secrets as $secret) {
            $this->assertNotSame('', $secret);
            $this->assertStringNotContainsString($secret, $dump);
        }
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
