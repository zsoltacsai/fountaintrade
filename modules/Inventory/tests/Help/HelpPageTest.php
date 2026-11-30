<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Help;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class HelpPageTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    public function test_a_manager_can_open_the_inventory_help_page(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('inventory.help'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('inventory/Help'));
    }

    public function test_a_cashier_cannot_open_the_inventory_help_page(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->get(route('inventory.help'))
            ->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('inventory.help'))
            ->assertRedirect(route('login'));
    }
}
