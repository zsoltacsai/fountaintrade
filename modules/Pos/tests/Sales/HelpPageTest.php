<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HelpPageTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_manager_can_open_the_help_page(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('pos.help'))->assertOk();
    }

    public function test_an_accountant_cannot_open_the_help_page(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->get(route('pos.help'))->assertForbidden();
    }

    public function test_a_guest_is_redirected_from_the_help_page(): void
    {
        $this->get(route('pos.help'))->assertRedirect(route('login'));
    }
}
