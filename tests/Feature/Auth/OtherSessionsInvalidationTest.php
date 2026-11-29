<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class OtherSessionsInvalidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_password_keeps_the_current_session_and_signs_out_the_other_one(): void
    {
        $user = User::factory()->create();
        $otherSessionHash = $this->sessionPasswordHash($user);

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $otherSessionHash])
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $freshUser = $user->refresh();
        $this->assertAuthenticatedAs($freshUser);
        $this->assertSame($this->sessionPasswordHash($freshUser), session('password_hash_web'));

        $this->get(route('profile.edit'))->assertOk();

        $this->assertOtherSessionIsSignedOut($freshUser, $otherSessionHash);
    }

    public function test_resetting_the_password_signs_out_existing_sessions(): void
    {
        $user = User::factory()->create();
        $otherSessionHash = $this->sessionPasswordHash($user);
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'reset-password',
            'password_confirmation' => 'reset-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertOtherSessionIsSignedOut($user->refresh(), $otherSessionHash);
    }

    public function test_a_session_with_the_current_password_hash_stays_signed_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $this->sessionPasswordHash($user)])
            ->get(route('profile.edit'))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    private function assertOtherSessionIsSignedOut(User $user, string $otherSessionHash): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $otherSessionHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    private function sessionPasswordHash(User $user): string
    {
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $guard->hashPasswordForCookie($user->getAuthPassword());
    }
}
