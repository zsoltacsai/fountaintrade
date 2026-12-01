<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HelpPageTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_a_manager_can_open_the_help_page(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('purchasing.help'))->assertOk();
    }

    public function test_a_cashier_cannot_open_the_help_page(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->get(route('purchasing.help'))->assertForbidden();
    }

    public function test_a_guest_is_redirected_from_the_help_page(): void
    {
        $this->get(route('purchasing.help'))->assertRedirect(route('login'));
    }
}
