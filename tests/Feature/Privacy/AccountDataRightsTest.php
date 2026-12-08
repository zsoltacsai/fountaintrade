<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AccountDataRightsTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    public function test_a_guest_cannot_export_account_data(): void
    {
        $this->get(route('account-data.export'))->assertRedirect(route('login'));
    }

    public function test_the_export_contains_the_account_memberships_and_consents_without_secrets(): void
    {
        $tenant = Tenant::create(['name' => 'Export Store', 'country_code' => 'HU']);
        $user = $this->memberWithRole($tenant, SystemRole::Cashier, ['name' => 'Cleo Cashier', 'email' => 'cleo@example.test']);

        $response = $this->actingAs($user)->get(route('account-data.export'))->assertOk();
        $document = json_decode((string) $response->getContent(), true);

        $this->assertSame('cleo@example.test', $document['account'][0]['email']);
        $this->assertSame('Export Store', $document['memberships'][0]['tenant_name']);
        $this->assertStringNotContainsString('password', (string) $response->getContent());
        $this->assertStringNotContainsString('remember_token', (string) $response->getContent());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->where('subject_type', 'user')->count());
        $this->assertSame('completed', DB::table('core_privacy_requests')->where('subject_type', 'user')->value('status'));
    }

    public function test_the_sole_owner_of_a_workspace_cannot_delete_the_account(): void
    {
        $tenant = Tenant::create(['name' => 'Sole Store', 'country_code' => 'HU']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('account');

        $this->assertNotNull(User::query()->find($owner->id));
        $this->assertSame(0, DB::table('core_privacy_requests')->count());
    }

    public function test_a_sole_owner_with_a_suspended_membership_cannot_delete_the_account(): void
    {
        $tenant = Tenant::create(['name' => 'Paused Store', 'country_code' => 'HU']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        DB::table('core_tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->update(['status' => 'suspended']);

        $this->actingAs($owner)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('account');

        $this->assertNotNull(User::query()->find($owner->id));
    }

    public function test_a_suspended_owner_can_delete_the_account_when_another_active_owner_remains(): void
    {
        $tenant = Tenant::create(['name' => 'Backed Store', 'country_code' => 'HU']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $this->memberWithRole($tenant, SystemRole::Owner);
        DB::table('core_tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->update(['status' => 'suspended']);

        $this->actingAs($owner)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertNull(User::query()->find($owner->id));
    }

    public function test_a_sole_active_owner_is_blocked_while_the_other_owner_is_suspended(): void
    {
        $tenant = Tenant::create(['name' => 'Half Store', 'country_code' => 'HU']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $other = $this->memberWithRole($tenant, SystemRole::Owner);
        DB::table('core_tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $other->id)->update(['status' => 'suspended']);

        $this->actingAs($owner)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('account');

        $this->assertNotNull(User::query()->find($owner->id));
    }

    public function test_an_owner_with_a_co_owner_can_delete_the_account_and_the_request_is_registered(): void
    {
        $tenant = Tenant::create(['name' => 'Shared Store', 'country_code' => 'HU']);
        $owner = $this->memberWithRole($tenant, SystemRole::Owner);
        $this->memberWithRole($tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertNull(User::query()->find($owner->id));
        $row = DB::table('core_privacy_requests')->where('subject_type', 'user')->first();
        $this->assertSame('erasure', $row->type);
        $this->assertSame('completed', $row->status);
        $this->assertNull($row->requested_by);
    }

    public function test_a_non_owner_member_can_delete_the_account(): void
    {
        $tenant = Tenant::create(['name' => 'Staff Store', 'country_code' => 'HU']);
        $this->memberWithRole($tenant, SystemRole::Owner);
        $cashier = $this->memberWithRole($tenant, SystemRole::Cashier);

        $this->actingAs($cashier)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertNull(User::query()->find($cashier->id));
    }
}
