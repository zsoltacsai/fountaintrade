<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Mail\TenantInvitationMail;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Tenancy\InvitationException;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class MemberLimitTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
        $this->app->make(PlanSeeder::class)->run();
    }

    public function test_a_starter_workspace_cannot_invite_a_second_user(): void
    {
        Mail::fake();
        $tenant = Tenant::create(['name' => 'Starter Shop']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, PlanSlug::Starter);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'second@example.test', 'role' => 'cashier'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        Mail::assertNotSent(TenantInvitationMail::class);
        $this->assertSame(0, TenantInvitation::query()->count());
    }

    public function test_pending_invitations_count_against_the_limit_and_a_resend_does_not(): void
    {
        Mail::fake();
        $tenant = Tenant::create(['name' => 'Business Shop']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, PlanSlug::Business);
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'a@example.test', 'role' => 'cashier'])->assertCreated();
        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'b@example.test', 'role' => 'cashier'])->assertCreated();
        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'a@example.test', 'role' => 'cashier'])->assertCreated();
        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'c@example.test', 'role' => 'cashier'])->assertUnprocessable();
    }

    public function test_a_workspace_without_a_plan_cannot_invite_anyone(): void
    {
        Mail::fake();
        $planless = Tenant::create(['name' => 'No Plan']);
        $owner = $this->memberWithRole($planless, SystemRole::Owner);
        $this->app->make(ManagesTenantContext::class)->set($planless->id);

        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'x@example.test', 'role' => 'cashier'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        Mail::assertNotSent(TenantInvitationMail::class);
        $this->assertSame(0, TenantInvitation::query()->count());
    }

    public function test_accepting_an_invitation_is_refused_for_a_workspace_without_a_plan(): void
    {
        $tenant = Tenant::create(['name' => 'Planless Shop']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, static fn () => TenantInvitation::create([
            'email' => 'late@example.test',
            'role' => 'cashier',
            'token_hash' => TenantInvitation::hashToken('planless-token'),
            'invited_by' => $owner->id,
            'expires_at' => now()->addDay(),
        ]));

        try {
            $this->app->make(TenantInvitationService::class)->accept('planless-token', null, 'Late User', 'a-long-password-123', legalAccepted: true);
            $this->fail('The invitation must not be accepted by a workspace without a plan.');
        } catch (InvitationException $exception) {
            $this->assertSame(409, $exception->statusCode());
        }

        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'late@example.test')->value('accepted_at'));
    }

    public function test_an_unlimited_plan_is_not_limited(): void
    {
        Mail::fake();
        $enterprise = Tenant::create(['name' => 'Big Shop']);
        $bigOwner = $this->memberWithRole($enterprise, SystemRole::Owner);
        $this->app->make(Entitlements::class)->assignPlanForTenant($enterprise->id, PlanSlug::Enterprise);
        $this->app->make(ManagesTenantContext::class)->set($enterprise->id);

        foreach (['p', 'q', 'r', 's'] as $name) {
            $this->actingAs($bigOwner)->postJson(route('core.invitations.store'), ['email' => $name.'@example.test', 'role' => 'cashier'])->assertCreated();
        }
    }

    public function test_accepting_an_invitation_is_refused_when_the_plan_changed_to_a_smaller_one(): void
    {
        $tenant = Tenant::create(['name' => 'Shrunk Shop']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Business);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($tenant->id, static fn () => TenantInvitation::create([
            'email' => 'late@example.test',
            'role' => 'cashier',
            'token_hash' => TenantInvitation::hashToken('late-token'),
            'invited_by' => $owner->id,
            'expires_at' => now()->addDay(),
        ]));
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Starter);

        try {
            $this->app->make(TenantInvitationService::class)->accept('late-token', null, 'Late User', 'a-long-password-123', legalAccepted: true);
            $this->fail('The invitation must not be accepted above the user limit.');
        } catch (InvitationException $exception) {
            $this->assertSame(409, $exception->statusCode());
        }

        $this->assertNull(TenantInvitation::withoutTenantScope()->where('email', 'late@example.test')->value('accepted_at'));
    }

    public function test_invitation_creation_and_acceptance_check_the_limit_under_a_tenant_row_lock(): void
    {
        Mail::fake();
        $tenant = Tenant::create(['name' => 'Locked Shop']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->assignPlanForTenant($tenant->id, PlanSlug::Business);
        $context = $this->app->make(ManagesTenantContext::class);
        $context->set($tenant->id);

        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });

        $this->actingAs($owner)->postJson(route('core.invitations.store'), ['email' => 'lock@example.test', 'role' => 'cashier'])->assertCreated();

        $lock = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `tenants`') && str_contains($sql, 'for update'));
        $insert = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'insert into `core_tenant_invitations`'));
        $this->assertNotNull($lock);
        $this->assertNotNull($insert);
        $this->assertLessThan($insert, $lock);

        $context->runAs($tenant->id, static fn () => TenantInvitation::create([
            'email' => 'accept@example.test',
            'role' => 'cashier',
            'token_hash' => TenantInvitation::hashToken('accept-token'),
            'invited_by' => $owner->id,
            'expires_at' => now()->addDay(),
        ]));
        $statements = [];

        $this->app->make(TenantInvitationService::class)->accept('accept-token', null, 'Accepted User', 'a-long-password-123', legalAccepted: true);

        $lock = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `tenants`') && str_contains($sql, 'for update'));
        $invitationLock = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'from `core_tenant_invitations`') && str_contains($sql, 'for update'));
        $attach = $this->firstIndex($statements, static fn (string $sql): bool => str_contains($sql, 'insert into `core_tenant_user`'));
        $this->assertNotNull($lock);
        $this->assertNotNull($invitationLock);
        $this->assertNotNull($attach);
        $this->assertLessThan($invitationLock, $lock);
        $this->assertLessThan($attach, $lock);
    }

    /**
     * @param  list<string>  $statements
     */
    private function firstIndex(array $statements, callable $matches): ?int
    {
        foreach ($statements as $index => $sql) {
            if ($matches($sql)) {
                return $index;
            }
        }

        return null;
    }
}
