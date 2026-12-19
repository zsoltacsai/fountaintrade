<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NavProductionApprovalHttpTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['invoicing-hu.nav.production_enabled' => true]);
    }

    public function test_the_page_state_shows_the_approval_and_the_owner_can_approve_and_withdraw_it(): void
    {
        [, $owner] = $this->navTenant();

        $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'))
            ->assertOk()
            ->assertJsonPath('production_approval.platform_enabled', true)
            ->assertJsonPath('production_approval.approved', false)
            ->assertJsonPath('production_approval.legal_name', 'Invoice Store Ltd.')
            ->assertJsonPath('environments.production.available', false);

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), ['confirmation' => '12345678-2-06', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('approval.approved', true);

        $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'))->assertJsonPath('environments.production.available', true);

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.revoke'), ['current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('approval.approved', false);
    }

    public function test_a_wrong_confirmation_or_password_is_a_validation_error_and_changes_nothing(): void
    {
        [, $owner] = $this->navTenant();

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), ['confirmation' => 'nope', 'current_password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('confirmation');
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), ['confirmation' => '12345678-2-06', 'current_password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['confirmation', 'current_password']);

        $this->assertSame(0, DB::table('invoicinghu_nav_production_approvals')->count());
    }

    public function test_only_the_owner_permission_may_approve_and_a_guest_cannot(): void
    {
        [, $accountant] = $this->navTenant(role: SystemRole::Accountant);
        $payload = ['confirmation' => '12345678-2-06', 'current_password' => 'password'];

        $this->actingAs($accountant)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), $payload)->assertForbidden();
        $this->app->make('auth')->forgetGuards();
        $this->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), $payload)->assertUnauthorized();
        $this->assertSame(0, DB::table('invoicinghu_nav_production_approvals')->count());
    }

    public function test_the_approval_is_refused_while_the_platform_switch_is_off(): void
    {
        config(['invoicing-hu.nav.production_enabled' => false]);
        [, $owner] = $this->navTenant();

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.production-approval.approve'), ['confirmation' => '12345678-2-06', 'current_password' => 'password'])->assertForbidden();
        $this->assertSame(0, DB::table('invoicinghu_nav_production_approvals')->count());
    }
}
