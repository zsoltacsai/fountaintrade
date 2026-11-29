<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $attributes = []): User
    {
        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
            ...$attributes,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com']]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_a_regular_user_is_forbidden(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);

        $this->actingAs($user)->get('/admin')->assertRedirect(route('verification.notice'));
    }

    public function test_an_unverified_administrator_is_asked_to_verify_the_email(): void
    {
        $user = $this->admin(['email_verified_at' => null]);

        $this->actingAs($user)->get('/admin')->assertRedirect(route('verification.notice'));
    }

    public function test_an_administrator_without_two_factor_is_redirected_to_the_security_page(): void
    {
        $user = $this->admin(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);

        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect(route('security.edit'));
    }

    public function test_an_administrator_with_two_factor_sees_the_dashboard(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk();
    }

    public function test_the_platform_admin_flag_is_shared_with_the_pages(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertInertia(fn ($page) => $page->where('platformAdmin', true));

        $this->actingAs(User::factory()->create(['email' => 'user@example.com']))
            ->get('/privacy')
            ->assertInertia(fn ($page) => $page->where('platformAdmin', false));
    }
}
