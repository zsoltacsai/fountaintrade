<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_consent_is_recorded_and_the_visitor_cookie_is_set(): void
    {
        $response = $this->post('/consent', [
            'categories' => ['necessary' => true, 'analytics' => true, 'marketing' => false],
            'source' => 'banner',
        ]);

        $response->assertRedirect();
        $response->assertCookie('vendolum_visitor');

        $row = $this->row();

        $this->assertSame('2026-11', $row['policy_version']);
        $this->assertSame('banner', $row['source']);
        $this->assertSame(
            ['necessary' => true, 'analytics' => true, 'marketing' => false],
            json_decode((string) $row['categories'], true),
        );
    }

    public function test_the_visitor_cookie_is_reused_across_decisions(): void
    {
        $first = $this->post('/consent', ['categories' => ['analytics' => false]]);
        $visitorId = $first->getCookie('vendolum_visitor')?->getValue();

        $this->assertIsString($visitorId);

        $second = $this->withCookie('vendolum_visitor', $visitorId)
            ->post('/consent', ['categories' => ['analytics' => true]]);

        $this->assertSame($visitorId, $second->getCookie('vendolum_visitor')?->getValue());
        $this->assertSame($visitorId, $this->row(['source' => 'banner'])->get('visitor_id'));
    }

    public function test_the_client_ip_is_hashed_and_the_user_agent_is_trimmed(): void
    {
        $this->withHeader('User-Agent', str_repeat('a', 400))
            ->post('/consent', ['categories' => ['analytics' => true]]);

        $row = $this->row();

        $hash = (string) $row['ip_hash'];

        $this->assertSame(64, strlen($hash));
        $this->assertNotSame('127.0.0.1', $hash);
        $this->assertSame(255, strlen((string) $row['user_agent']));
    }

    public function test_the_necessary_category_is_always_recorded_as_granted(): void
    {
        $this->post('/consent', ['categories' => ['necessary' => false]]);

        /** @var array<string, bool> $categories */
        $categories = json_decode((string) $this->row()['categories'], true);

        $this->assertTrue($categories['necessary']);
        $this->assertFalse($categories['analytics']);
        $this->assertFalse($categories['marketing']);
    }

    public function test_the_consent_payload_is_validated(): void
    {
        $this->post('/consent', [])->assertSessionHasErrors('categories');
        $this->post('/consent', ['categories' => 'all'])->assertSessionHasErrors('categories');
        $this->post('/consent', ['categories' => ['analytics' => 'yes']])->assertSessionHasErrors('categories.analytics');
        $this->post('/consent', ['categories' => [], 'source' => 'elsewhere'])->assertSessionHasErrors('source');
    }

    public function test_the_cookie_policy_is_shared_with_the_pages(): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Welcome')
            ->where('consent.policyVersion', '2026-11')
            ->where('consent.categories', ['necessary', 'analytics', 'marketing']),
        );
    }

    public function test_the_decision_is_stored_in_a_server_readable_cookie_and_shared_with_the_pages(): void
    {
        $response = $this->post('/consent', ['categories' => ['analytics' => true, 'marketing' => false]]);

        $response->assertCookie('vendolum_consent');

        $payload = json_decode((string) $response->getCookie('vendolum_consent')?->getValue(), true);

        $this->assertSame('2026-11', $payload['version']);
        $this->assertSame(['analytics' => true, 'marketing' => false], $payload['categories']);

        $this->withCookie('vendolum_consent', (string) json_encode($payload))
            ->get('/')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('consent.decision.decided', true)
                ->where('consent.decision.categories.analytics', true)
                ->where('consent.decision.categories.marketing', false)
                ->where('consent.decision.globalPrivacyControl', false),
            );
    }

    public function test_an_undecided_visitor_gets_only_the_necessary_category_in_the_shared_decision(): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('consent.decision.decided', false)
            ->where('consent.decision.categories.necessary', true)
            ->where('consent.decision.categories.analytics', false)
            ->where('consent.decision.categories.marketing', false),
        );
    }

    public function test_global_privacy_control_turns_analytics_and_marketing_off_in_the_log_and_the_cookie(): void
    {
        $response = $this->withHeader('Sec-GPC', '1')
            ->post('/consent', ['categories' => ['analytics' => true, 'marketing' => true]]);

        $row = $this->row();

        /** @var array<string, bool> $categories */
        $categories = json_decode((string) $row['categories'], true);

        $this->assertFalse($categories['marketing']);
        $this->assertFalse($categories['analytics']);
        $this->assertSame(1, (int) $row['gpc']);

        $payload = json_decode((string) $response->getCookie('vendolum_consent')?->getValue(), true);

        $this->assertFalse($payload['categories']['marketing']);
        $this->assertFalse($payload['categories']['analytics']);

        $this->withHeader('Sec-GPC', '1')->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('consent.decision.globalPrivacyControl', true),
        );
    }

    public function test_the_gpc_flag_is_off_without_the_signal(): void
    {
        $this->post('/consent', ['categories' => ['marketing' => true]]);

        $this->assertSame(0, (int) $this->row()['gpc']);
    }

    public function test_the_privacy_page_is_public(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('legal/Document'),
            );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function row(array $extra = []): Collection
    {
        $row = DB::table('core_consent_logs')->where($extra)->orderByDesc('id')->first();

        $this->assertNotNull($row);

        return collect((array) $row);
    }
}
