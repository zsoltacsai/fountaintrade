<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Models\User;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class OverviewTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use RefreshDatabase;

    public function test_the_overview_renders_for_an_owner_with_the_flag_on(): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get(route('channels.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('channels/Index')->where('connections', []));
    }

    public function test_the_help_page_renders(): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('channels.help'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('channels/Help'));
    }

    public function test_the_pages_are_not_found_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('channels.index'))->assertNotFound();
        $this->actingAs($owner)->get(route('channels.help'))->assertNotFound();
    }

    public function test_a_workspace_without_the_module_in_its_plan_is_refused(): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('channels.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('channels.help'))->assertForbidden();
    }

    public function test_a_cashier_cannot_open_the_pages(): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->getJson(route('channels.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('channels.help'))->assertForbidden();
    }

    public function test_a_member_of_another_workspace_is_not_served_this_workspace(): void
    {
        $this->enableFeature('channels.connections');
        [$tenantA] = $this->tenantWithMember();
        $outsider = User::factory()->create();
        $this->actAsTenant($tenantA);

        $this->actingAs($outsider)->getJson(route('channels.index'))->assertStatus(409);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->enableFeature('channels.connections');

        $this->get(route('channels.index'))->assertRedirect();
    }
}
