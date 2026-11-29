<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        Tenant::create(['name' => 'Corner Shop'])->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_users_without_a_workspace_are_sent_to_the_workspace_page()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
    }

    public function test_the_dashboard_shows_the_name_day_in_hungarian(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        Tenant::create(['name' => 'Corner Shop'])->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);

        $expected = $this->app->make(NameDays::class)->forDate(CarbonImmutable::now());
        $this->assertNotEmpty($expected);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Dashboard')
                ->where('nameDays', $expected),
            );
    }

    public function test_the_dashboard_hides_the_name_day_in_other_languages(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        Tenant::create(['name' => 'Corner Shop'])->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Dashboard')
                ->where('nameDays', null),
            );
    }
}
