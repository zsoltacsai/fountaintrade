<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class EntryPointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_marketing_page_is_public(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Welcome'));

        $this->assertGuest();
    }

    public function test_the_welcome_hero_is_translated_in_both_languages(): void
    {
        $this->assertSame('Kassza és készlet egy helyen.', __('welcome.hero.title_lead', [], 'hu').' '.__('welcome.hero.title_highlight', [], 'hu'));
        $this->assertSame('Checkout and stock in one place.', __('welcome.hero.title_lead', [], 'en').' '.__('welcome.hero.title_highlight', [], 'en'));

        $this->assertSame('Vendolum', __('welcome.product', [], 'hu'));
        $this->assertSame('Vendolum', __('welcome.product', [], 'en'));

        foreach (['welcome.hero.subtitle', 'welcome.cta.account', 'welcome.cta.demo'] as $key) {
            foreach (['hu', 'en'] as $locale) {
                $this->assertNotSame($key, __($key, [], $locale), "{$key} is missing in {$locale}");
            }
        }
    }

    public function test_the_marketing_copy_names_unfinished_capabilities_only_where_they_are_marked_as_coming_soon(): void
    {
        $comingSoonKeys = [
            'welcome.features.invoicing.title',
            'welcome.features.invoicing.description',
            'welcome.features.channels.title',
            'welcome.features.channels.description',
            'welcome.features.offline.title',
            'welcome.features.offline.description',
            'welcome.features.assistant.title',
            'welcome.features.assistant.description',
            'welcome.faq.q4',
            'welcome.faq.a4',
        ];
        $unfinished = '/NAV|Billingo|Számlázz|WooCommerce|Shopify|PrestaShop|Allegro|Marketplace|piactér|marketplace|\bAI\b|Stripe|GDPR|Copilot|törzsvásárlói|loyalty/u';

        foreach (['hu', 'en'] as $locale) {
            $messages = json_decode((string) file_get_contents(lang_path($locale.'.json')), true, 512, JSON_THROW_ON_ERROR);

            foreach ($messages as $key => $text) {
                if (! str_starts_with((string) $key, 'welcome.') || str_starts_with((string) $key, 'welcome.cookies.') || in_array($key, $comingSoonKeys, true)) {
                    continue;
                }

                $this->assertDoesNotMatchRegularExpression($unfinished, (string) $text, "{$key} ({$locale}) names a capability that is not live yet");
            }
        }
    }

    public function test_guests_are_sent_to_the_login_page_from_the_app_routes(): void
    {
        $this->get('/app')->assertRedirect(route('login'));
        $this->get('/app/settings/profile')->assertRedirect(route('login'));
        $this->get('/app/settings/security')->assertRedirect(route('login'));
    }

    public function test_the_legacy_dashboard_path_redirects_to_the_app(): void
    {
        $this->get('/dashboard')->assertRedirect('/app');
    }

    public function test_the_legacy_settings_path_redirects_into_the_app(): void
    {
        $this->get('/settings')->assertRedirect('/app/settings/profile');
        $this->get('/settings/profile')->assertRedirect('/app/settings/profile');
        $this->get('/settings/security')->assertRedirect('/app/settings/security');
        $this->get('/settings/appearance')->assertRedirect('/app/settings/appearance');
    }

    public function test_the_dashboard_lives_under_the_app_prefix(): void
    {
        $this->assertSame(url('/app'), route('dashboard'));

        $user = User::factory()->create();
        Tenant::create(['name' => 'Corner Shop'])->users()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);

        $this->actingAs($user)->get('/app')->assertOk();
    }

    public function test_the_account_pages_live_under_the_app_prefix(): void
    {
        $this->assertSame(url('/app/settings/profile'), route('profile.edit'));
        $this->assertSame(url('/app/settings/security'), route('security.edit'));
        $this->assertSame(url('/app/settings/appearance'), route('appearance.edit'));
    }
}
