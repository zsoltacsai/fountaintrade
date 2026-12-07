<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ConsentSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get('/app/settings/privacy')->assertRedirect(route('login'));
    }

    public function test_the_page_shows_the_current_undecided_state_and_an_empty_history(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/app/settings/privacy')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('settings/Privacy')
                ->where('history', [])
                ->where('defaultModel', null)
                ->where('consent.decision.decided', false),
            );
    }

    public function test_a_decision_made_in_the_settings_is_listed_in_the_history(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/consent', ['categories' => ['analytics' => true, 'marketing' => false], 'source' => 'settings'])
            ->assertRedirect();

        $this->actingAs($user)
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->has('history', 1)
                ->where('history.0.source', 'settings')
                ->where('history.0.categories.analytics', true)
                ->where('history.0.categories.marketing', false)
                ->where('history.0.globalPrivacyControl', false),
            );
    }

    public function test_the_withdrawal_is_recorded_as_a_new_history_entry(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/consent', ['categories' => ['analytics' => true], 'source' => 'settings']);
        $this->actingAs($user)->post('/consent', ['categories' => ['analytics' => false, 'marketing' => false], 'source' => 'settings']);

        $this->actingAs($user)
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->has('history', 2)
                ->where('history.0.categories.analytics', false)
                ->where('history.1.categories.analytics', true),
            );
    }

    public function test_two_accounts_in_the_same_browser_see_only_their_own_history(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $recorded = $this->actingAs($first)
            ->post('/consent', ['categories' => ['analytics' => true], 'source' => 'settings']);
        $visitor = $recorded->getCookie('vendolum_visitor')?->getValue();

        $this->assertIsString($visitor);

        $this->actingAs($second)->withCookie('vendolum_visitor', $visitor)
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history', []));

        $this->actingAs($first)->withCookie('vendolum_visitor', $visitor)
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('history', 1));
    }

    public function test_the_history_of_another_user_is_not_shown(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->post('/consent', ['categories' => ['analytics' => true], 'source' => 'settings']);

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->actingAs(User::factory()->create())
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('history', []));
    }

    public function test_the_signal_of_the_browser_is_shown_to_the_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->withHeader('Sec-GPC', '1')
            ->get('/app/settings/privacy')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('consent.decision.globalPrivacyControl', true),
            );
    }
}
