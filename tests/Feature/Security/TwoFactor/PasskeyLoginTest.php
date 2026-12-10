<?php

declare(strict_types=1);

namespace Tests\Feature\Security\TwoFactor;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

final class PasskeyLoginTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    public function test_a_passkey_sign_in_is_the_second_factor_and_skips_the_totp_challenge(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->fakePasskeyVerificationFor($user);

        $this->getJson(route('passkey.login-options'))->assertOk();

        $this->postJson(route('passkey.login'), ['credential' => $this->assertionPayload()])->assertSuccessful();

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login.id'));
    }

    public function test_a_password_sign_in_still_requires_the_totp_challenge_for_the_same_user(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->assertSame($user->getKey(), session('login.id'));
    }

    private function fakePasskeyVerificationFor(User $user): void
    {
        $this->app->instance(VerifyPasskey::class, new class($user) extends VerifyPasskey
        {
            public function __construct(private readonly User $user) {}

            public function __invoke(
                PublicKeyCredential $credential,
                PublicKeyCredentialRequestOptions $options,
                ?PasskeyUser $user = null,
            ): Passkey {
                $passkey = new Passkey;
                $passkey->setRelation('user', $this->user);

                return $passkey;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function assertionPayload(): array
    {
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => 'AAAA', 'origin' => config('app.url')], JSON_THROW_ON_ERROR);

        return [
            'id' => 'AAAA',
            'rawId' => 'AAAA',
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
                'authenticatorData' => Base64UrlSafe::encodeUnpadded(str_repeat("\0", 37)),
                'signature' => 'AAAA',
            ],
        ];
    }
}
