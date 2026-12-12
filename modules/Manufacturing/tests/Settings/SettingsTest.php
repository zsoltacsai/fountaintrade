<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Settings;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SettingsTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    public function test_the_defaults_apply_until_the_owner_saves_the_settings(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('manufacturing.settings.edit'))
            ->assertOk()
            ->assertJsonPath('settings.mode', 'simple')
            ->assertJsonPath('settings.default_location_id', null)
            ->assertJsonPath('settings.over_completion_basis_points', 0);

        $this->assertSame(0, DB::table('manufacturing_settings')->count());
    }

    public function test_the_owner_saves_the_settings_and_the_change_is_audited(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $locationId = $this->createLocation($tenantId);

        $payload = ['mode' => 'full', 'default_location_id' => $locationId, 'over_completion_basis_points' => 250];

        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), $payload)
            ->assertOk()
            ->assertJsonPath('settings.mode', 'full');
        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$payload, 'over_completion_basis_points' => 300])->assertOk();

        $this->assertSame(1, DB::table('manufacturing_settings')->where('tenant_id', $tenantId)->count());
        $this->actingAs($owner)->getJson(route('manufacturing.settings.edit'))
            ->assertJsonPath('settings.default_location_id', $locationId)
            ->assertJsonPath('settings.over_completion_basis_points', 300);
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'manufacturing.settings.updated')->where('tenant_id', $tenantId)->count());
    }

    public function test_invalid_input_and_foreign_or_inactive_locations_are_rejected(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherTenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $foreign = $this->createLocation($otherTenantId);
        $inactive = $this->createLocation($tenantId, ['active' => false]);
        $valid = ['mode' => 'simple', 'default_location_id' => null, 'over_completion_basis_points' => 0];

        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$valid, 'mode' => 'chaos'])->assertJsonValidationErrors('mode');
        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$valid, 'over_completion_basis_points' => 5001])->assertJsonValidationErrors('over_completion_basis_points');
        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$valid, 'over_completion_basis_points' => -1])->assertJsonValidationErrors('over_completion_basis_points');
        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$valid, 'default_location_id' => $foreign])->assertJsonValidationErrors('default_location_id');
        $this->actingAs($owner)->putJson(route('manufacturing.settings.update'), [...$valid, 'default_location_id' => $inactive])->assertJsonValidationErrors('default_location_id');
        $this->assertSame(0, DB::table('manufacturing_settings')->count());
    }

    public function test_a_manager_cannot_change_the_settings(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('manufacturing.settings.update'), ['mode' => 'full', 'default_location_id' => null, 'over_completion_basis_points' => 0])->assertForbidden();
        $this->assertSame(0, DB::table('manufacturing_settings')->count());
    }

    public function test_the_settings_belong_to_one_tenant(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$firstId, $first] = $this->tenantWithMember();
        [$secondId, $second] = $this->tenantWithMember();

        $this->actAsTenant($firstId);
        $this->actingAs($first)->putJson(route('manufacturing.settings.update'), ['mode' => 'full', 'default_location_id' => null, 'over_completion_basis_points' => 100])->assertOk();

        $this->actAsTenant($secondId);
        $this->actingAs($second)->getJson(route('manufacturing.settings.edit'))
            ->assertJsonPath('settings.mode', 'simple')
            ->assertJsonPath('settings.over_completion_basis_points', 0);
    }

    public function test_the_pages_are_hidden_while_the_flag_is_off_and_for_plans_without_the_module(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get(route('manufacturing.index'))->assertNotFound();

        $this->enableFeature('manufacturing.boms');
        $this->actingAs($owner)->get(route('manufacturing.index'))->assertOk();

        [$startTenantId, $startOwner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($startTenantId);
        $this->actingAs($startOwner)->get(route('manufacturing.index'))->assertForbidden();
    }

    public function test_the_overview_the_settings_and_the_help_pages_render(): void
    {
        $this->enableFeature('manufacturing.boms');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get(route('manufacturing.index'))->assertOk();
        $this->actingAs($owner)->get(route('manufacturing.settings.edit'))->assertOk();
        $this->actingAs($owner)->get(route('manufacturing.help'))->assertOk();
    }

    public function test_a_guest_is_redirected_to_the_login(): void
    {
        $this->enableFeature('manufacturing.boms');

        $this->get(route('manufacturing.index'))->assertRedirect(route('login'));
    }
}
