<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Reports;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Reports\Tests\Concerns\InteractsWithReportTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HelpPageTest extends TestCase
{
    use InteractsWithReportTenants;
    use RefreshDatabase;

    public function test_a_manager_can_open_the_help_page(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('reports.help'))->assertOk();
    }

    public function test_a_cashier_cannot_open_the_help_page(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->get(route('reports.help'))->assertForbidden();
    }

    public function test_a_guest_is_redirected_from_the_help_page(): void
    {
        $this->get(route('reports.help'))->assertRedirect(route('login'));
    }
}
