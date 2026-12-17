<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Invoices\FeatureLegacyProviderPolicy;
use FountainTrade\Invoicing\Invoices\LegacyProviderOverrides;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LegacyProviderOverrideTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.admins' => ['admin@example.com']]);
    }

    public function test_a_tenant_manager_and_a_tenant_owner_cannot_switch_the_override_on(): void
    {
        foreach ([SystemRole::Manager, SystemRole::Owner] as $role) {
            [$tenantId, $member] = $this->tenantWithMember($role);
            $this->actAsTenant($tenantId);

            $this->actingAs($member)->putJson(route('invoicing.admin.legacy-providers.grant'), ['tenant_id' => $tenantId, 'reason' => 'Please let us keep it'])->assertForbidden();
            $this->actingAs($member)->putJson(route('invoicing.admin.legacy-providers.grant'), ['reason' => 'Please let us keep it'])->assertForbidden();
            $this->actingAs($member)->deleteJson(route('invoicing.admin.legacy-providers.revoke'), ['tenant_id' => $tenantId, 'reason' => 'Please let us keep it'])->assertForbidden();

            $this->assertFalse($this->visible($tenantId));
        }

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', LegacyProviderOverrides::AUDIT_ACTION)->count());
        $this->assertSame(0, DB::table('core_feature_flags')->where('flag', FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG)->count());
    }

    public function test_guests_and_administrators_without_two_factor_cannot_use_the_override_endpoint(): void
    {
        $this->putJson(route('invoicing.admin.legacy-providers.grant'), ['reason' => 'No session at all'])->assertUnauthorized();

        $withoutTwoFactor = User::factory()->create(['email' => 'admin@example.com', 'email_verified_at' => now()]);
        $this->actingAs($withoutTwoFactor)->putJson(route('invoicing.admin.legacy-providers.grant'), ['reason' => 'No second factor'])->assertRedirect();

        $this->assertSame(0, DB::table('core_feature_flags')->where('flag', FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG)->count());
    }

    public function test_a_platform_administrator_grants_and_revokes_a_tenant_exception_with_an_audit_trail(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $administrator = $this->administrator();

        $this->actingAs($administrator)->putJson(route('invoicing.admin.legacy-providers.grant'), ['tenant_id' => $tenantId, 'reason' => 'Pilot tenant keeps its connection'])
            ->assertOk()->assertJsonPath('state', 'granted')->assertJsonPath('scope', 'tenant');

        $this->assertTrue($this->visible($tenantId));
        $this->assertFalse($this->visible($otherTenantId));
        $audit = DB::table('core_audit_logs')->where('action', LegacyProviderOverrides::AUDIT_ACTION)->first();
        $this->assertNotNull($audit);
        $this->assertSame($tenantId, (int) $audit->tenant_id);
        $this->assertSame($administrator->id, (int) $audit->actor_id);
        $this->assertStringContainsString('Pilot tenant keeps its connection', (string) $audit->context);
        $this->assertNotNull($audit->occurred_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'feature_flag.changed')->where('subject_id', FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG)->count());

        $this->actingAs($administrator)->deleteJson(route('invoicing.admin.legacy-providers.revoke'), ['tenant_id' => $tenantId, 'reason' => 'Migration finished'])
            ->assertOk()->assertJsonPath('state', 'revoked');

        $this->assertFalse($this->visible($tenantId));
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', LegacyProviderOverrides::AUDIT_ACTION)->count());
    }

    public function test_a_platform_wide_override_and_input_validation(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $administrator = $this->administrator();

        $this->actingAs($administrator)->putJson(route('invoicing.admin.legacy-providers.grant'), ['reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($administrator)->putJson(route('invoicing.admin.legacy-providers.grant'), ['tenant_id' => 999999, 'reason' => 'Unknown tenant check'])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->assertFalse($this->visible($tenantId));

        $this->actingAs($administrator)->putJson(route('invoicing.admin.legacy-providers.grant'), ['reason' => 'Platform wide exception'])->assertOk()->assertJsonPath('scope', 'platform');

        $this->assertTrue($this->visible($tenantId));
    }

    public function test_the_service_entry_itself_refuses_anyone_but_a_platform_administrator(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $overrides = $this->app->make(LegacyProviderOverrides::class);

        try {
            $overrides->grant($manager, $tenantId, 'A manager asks for it');
            $this->fail('A tenant member must not be able to grant the override.');
        } catch (AuthorizationException) {
            $this->assertFalse($this->visible($tenantId));
        }

        $this->expectException(AuthorizationException::class);
        $overrides->revoke($manager, $tenantId, 'A manager asks for it');
    }

    private function visible(int $tenantId): bool
    {
        return $this->app->make(FeatureFlags::class)->active(FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG, new FeatureContext($tenantId));
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
