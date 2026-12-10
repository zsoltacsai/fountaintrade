<?php

declare(strict_types=1);

namespace Tests\Unit\Security\TwoFactor;

use App\Models\User;
use App\Security\TwoFactor\RecoveryCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use Tests\TestCase;

final class RecoveryCodesTest extends TestCase
{
    use RefreshDatabase;

    private RecoveryCodes $codes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->codes = $this->app->make(RecoveryCodes::class);
    }

    public function test_eight_distinct_codes_are_generated(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $generated = $this->codes->generate($user);

        $this->assertCount(8, $generated);
        $this->assertCount(8, array_unique($generated));
        $this->assertSame(8, $this->codes->remaining($user->fresh()));

        foreach ($generated as $code) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}-[A-Za-z0-9]{10}$/', $code);
        }
    }

    public function test_only_hashes_are_stored(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $generated = $this->codes->generate($user);
        $stored = Fortify::currentEncrypter()->decrypt((string) $user->fresh()->two_factor_recovery_codes);

        foreach ($generated as $code) {
            $this->assertStringNotContainsString($code, $stored);
            $this->assertStringContainsString(hash('sha256', $code), $stored);
        }

        $this->assertStringNotContainsString($generated[0], (string) $user->fresh()->two_factor_recovery_codes);
    }

    public function test_a_code_works_exactly_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $generated = $this->codes->generate($user);

        $this->assertSame(7, $this->codes->consume($user, $generated[0]));
        $this->assertNull($this->codes->consume($user, $generated[0]));
        $this->assertSame(6, $this->codes->consume($user->fresh(), $generated[1]));
        $this->assertSame(6, $this->codes->remaining($user->fresh()));
    }

    public function test_surrounding_whitespace_is_ignored(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $generated = $this->codes->generate($user);

        $this->assertSame(7, $this->codes->consume($user, '  '.$generated[2]."\n"));
    }

    public function test_unknown_and_empty_codes_are_rejected_and_nothing_is_consumed(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->codes->generate($user);

        $this->assertNull($this->codes->consume($user, ''));
        $this->assertNull($this->codes->consume($user, '   '));
        $this->assertNull($this->codes->consume($user, 'aaaaaaaaaa-bbbbbbbbbb'));
        $this->assertSame(8, $this->codes->remaining($user->fresh()));
    }

    public function test_the_codes_of_another_user_do_not_work(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $other = User::factory()->withTwoFactor()->create();
        $ownerCodes = $this->codes->generate($owner);
        $this->codes->generate($other);

        $this->assertNull($this->codes->consume($other, $ownerCodes[0]));
        $this->assertSame(8, $this->codes->remaining($owner->fresh()));
    }

    public function test_regenerating_invalidates_the_previous_codes(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $first = $this->codes->generate($user);
        $second = $this->codes->generate($user->fresh());

        $this->assertNull($this->codes->consume($user->fresh(), $first[0]));
        $this->assertSame(7, $this->codes->consume($user->fresh(), $second[0]));
    }

    public function test_plaintext_codes_of_the_old_format_are_not_accepted(): void
    {
        $user = User::factory()->create([
            'two_factor_recovery_codes' => encrypt(json_encode(['legacy-code-1'])),
        ]);

        $this->assertSame(0, $this->codes->remaining($user));
        $this->assertNull($this->codes->consume($user, 'legacy-code-1'));
    }

    public function test_a_user_without_codes_has_none_remaining(): void
    {
        $this->assertSame(0, $this->codes->remaining(User::factory()->create()));
    }
}
