<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Registration;

use App\Models\User;
use FountainTrade\Core\Console\Commands\PruneUnverifiedRegistrations;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\PendingCommand;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class UnverifiedRegistrationExpiryTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CountryVatSeeder::class);
        Notification::fake();
    }

    public function test_a_new_registration_expires_after_the_configured_hours(): void
    {
        $this->freezeTime();

        $user = $this->register();

        $this->assertNotNull($user->registration_expires_at);
        $this->assertSame(now()->addHours(12)->getTimestamp(), $user->registration_expires_at->getTimestamp());
    }

    public function test_the_expiry_follows_the_configuration(): void
    {
        config(['core_tenancy.registration.unverified_ttl_hours' => 3]);
        $this->freezeTime();

        $user = $this->register();

        $this->assertSame(now()->addHours(3)->getTimestamp(), $user->registration_expires_at?->getTimestamp());
    }

    public function test_the_expiry_can_be_switched_off(): void
    {
        config(['core_tenancy.registration.unverified_ttl_hours' => 0]);

        $this->assertNull($this->register()->registration_expires_at);
    }

    public function test_the_verification_link_lives_as_long_as_the_registration_deadline(): void
    {
        $this->assertSame(12 * 60, config('auth.verification.expire'));
    }

    public function test_the_verification_mail_names_the_deadline(): void
    {
        $user = $this->register();

        $message = (new VerifyEmail)->toMail($user);
        $this->assertInstanceOf(MailMessage::class, $message);

        $this->assertContains(__('core::registration.verification.deadline', ['hours' => 12]), $message->introLines);
    }

    public function test_the_verification_mail_of_an_account_without_a_deadline_has_no_deadline_line(): void
    {
        $user = User::factory()->unverified()->create();

        $message = (new VerifyEmail)->toMail($user);
        $this->assertInstanceOf(MailMessage::class, $message);

        $this->assertNotContains(__('core::registration.verification.deadline', ['hours' => 12]), $message->introLines);
    }

    public function test_the_verification_page_shows_the_deadline(): void
    {
        $user = $this->register();

        $this->actingAs($user)->get(route('verification.notice'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/VerifyEmail')
                ->where('expiresAt', $user->registration_expires_at?->toIso8601String()));
    }

    public function test_verifying_the_email_clears_the_deadline(): void
    {
        $user = $this->register();

        $this->actingAs($user)->get(URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        ))->assertRedirect();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->hasVerifiedEmail());
        $this->assertNull($fresh->registration_expires_at);
    }

    public function test_an_expired_unverified_registration_is_removed_with_its_workspace(): void
    {
        $user = $this->register();
        $tenant = Tenant::query()->firstOrFail();
        $this->assertSame(1, DB::table('core_tenant_entitlements')->where('tenant_id', $tenant->id)->count());

        $this->travel(13)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME)
            ->expectsOutput('Removed 1 unverified registration(s), skipped 0.')
            ->assertSuccessful();

        $this->assertNull(User::query()->find($user->id));
        $this->assertNull(Tenant::withTrashed()->find($tenant->id));
        $this->assertSame(0, DB::table('core_tenant_user')->count());
        $this->assertSame(0, DB::table('core_tenant_entitlements')->count());
        $this->assertSame(0, DB::table('core_tenant_profiles')->count());

        $entry = DB::table('core_audit_logs')->where('action', 'registration.expired')->first();
        $this->assertNotNull($entry);
        $this->assertSame('system', $entry->actor_type);
        $this->assertSame((string) $user->id, $entry->subject_id);
        $this->assertStringNotContainsString('owner@example.test', (string) json_encode($entry));
    }

    public function test_a_registration_that_has_not_yet_expired_is_kept(): void
    {
        $user = $this->register();

        $this->travel(11)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME)->assertSuccessful();

        $this->assertNotNull(User::query()->find($user->id));
        $this->assertSame(1, Tenant::query()->count());
    }

    public function test_a_verified_account_is_never_removed(): void
    {
        $user = $this->register();

        $this->actingAs($user)->get(URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        ));

        $this->travel(48)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME)->assertSuccessful();

        $this->assertNotNull(User::query()->find($user->id));
        $this->assertSame(1, Tenant::query()->count());
    }

    public function test_an_email_change_after_verification_does_not_make_the_account_expire(): void
    {
        $user = $this->register();
        $user->forceFill(['email_verified_at' => now(), 'registration_expires_at' => null])->save();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->travel(48)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME)->assertSuccessful();

        $this->assertNotNull(User::query()->find($user->id));
    }

    public function test_an_unverified_account_without_a_deadline_is_never_removed(): void
    {
        $legacy = User::factory()->unverified()->create();

        $this->travel(365)->days();

        $this->command(PruneUnverifiedRegistrations::NAME)->assertSuccessful();

        $this->assertNotNull(User::query()->find($legacy->id));
    }

    public function test_a_workspace_that_has_other_members_is_not_removed(): void
    {
        $user = $this->register();
        $tenant = Tenant::query()->firstOrFail();
        $colleague = User::factory()->create();
        $this->joinTenant($tenant, $colleague, 'cashier');

        $this->travel(13)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME)
            ->expectsOutput('Removed 0 unverified registration(s), skipped 1.')
            ->assertSuccessful();

        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNotNull(Tenant::query()->find($tenant->id));
        $this->assertNotNull(User::query()->find($colleague->id));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'registration.expired')->count());
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $user = $this->register();

        $this->travel(13)->hours();

        $this->command(PruneUnverifiedRegistrations::NAME, ['--dry-run' => true])
            ->expectsOutput('1 unverified registration(s) would be removed, 0 skipped.')
            ->assertSuccessful();

        $this->assertNotNull(User::query()->find($user->id));
        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'registration.expired')->count());
    }

    public function test_the_command_is_scheduled_hourly_without_overlapping(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(static fn (Event $event): bool => str_contains((string) $event->command, PruneUnverifiedRegistrations::NAME));

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    private function register(string $email = 'owner@example.test'): User
    {
        $this->post(route('register.store'), [
            'plan' => 'business',
            'country_code' => 'HU',
            'company_type' => 'company',
            'legal_name' => 'Minta Kereskedelmi Kft.',
            'tax_number' => '12345678-2-42',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Nador',
            'headquarters_street_type' => 'utca',
            'headquarters_house_number' => '12',
            'name' => 'Owner User',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ])->assertRedirect();

        return User::query()->where('email', $email)->firstOrFail();
    }
}
