<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com']]);

        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_the_plans_page_lists_the_catalogue(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/plans')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/plans/Index')
                ->has('plans', 4)
                ->has('addons', 2),
            );
    }

    public function test_the_system_page_shows_the_runtime_and_the_checks(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/system')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/System')
                ->has('checks')
                ->where('runtime.environment', app()->environment())
                ->has('counts.tenants'),
            );
    }
}
