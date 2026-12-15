<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
        $this->seed(CountryVatSeeder::class);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/Register')
                ->has('countries', 29)
                ->has('plans', 3)
                ->where('referral.active', false)
                ->has('legalVersions.terms')
                ->has('legalVersions.privacy'));
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->post(route('register.store'), [
            'plan' => 'business',
            'country_code' => 'HU',
            'company_type' => 'company',
            'legal_name' => 'Test Kft.',
            'short_name' => 'Test',
            'tax_number' => '12345678-2-42',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Nador',
            'headquarters_street_type' => 'utca',
            'headquarters_house_number' => '12',
            'name' => 'Test User',
            'email' => 'Test@Example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => true,
            'privacy_accepted' => true,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $response->assertSessionHas(TenantSelector::SESSION_KEY);

        $user = User::query()->where('email', 'test@example.com')->first();
        $this->assertInstanceOf(User::class, $user);
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNotNull($user->privacy_accepted_at);

        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }
}
