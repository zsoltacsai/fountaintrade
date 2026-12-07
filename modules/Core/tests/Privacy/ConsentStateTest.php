<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ConsentStateTest extends TestCase
{
    public function test_a_visitor_without_a_cookie_has_only_the_necessary_category(): void
    {
        $decision = $this->state()->decision($this->request());

        $this->assertFalse($decision->decided());
        $this->assertNull($decision->policyVersion);
        $this->assertTrue($decision->allows(ConsentCategory::Necessary));
        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    public function test_the_stored_choice_is_read_back(): void
    {
        $choice = new ConsentChoice(['analytics' => true, 'marketing' => true], '2026-11');
        $request = $this->request($this->state()->encode($choice));

        $decision = $this->state()->decision($request);

        $this->assertTrue($decision->decided());
        $this->assertSame('2026-11', $decision->policyVersion);
        $this->assertInstanceOf(CarbonImmutable::class, $decision->decidedAt);
        $this->assertTrue($this->state()->allows($request, ConsentCategory::Analytics));
        $this->assertTrue($this->state()->allows($request, ConsentCategory::Marketing));
    }

    public function test_a_choice_for_another_policy_version_counts_as_undecided(): void
    {
        $request = $this->request($this->state()->encode(new ConsentChoice(['analytics' => true], '2025-01')));

        $decision = $this->state()->decision($request);

        $this->assertFalse($decision->decided());
        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
    }

    public function test_a_malformed_cookie_counts_as_undecided(): void
    {
        foreach (['not json', '[]', '{"version":"2026-11"}', '{"version":"2026-11","categories":[],"decided_at":"never"}'] as $raw) {
            $this->assertFalse($this->state()->decision($this->request($raw))->decided(), $raw);
        }
    }

    public function test_global_privacy_control_blocks_analytics_and_marketing_even_after_a_consent(): void
    {
        $cookie = $this->state()->encode(new ConsentChoice(['analytics' => true, 'marketing' => true], '2026-11'));
        $request = $this->request($cookie, ['Sec-GPC' => '1']);

        $decision = $this->state()->decision($request);

        $this->assertTrue($decision->globalPrivacyControl);
        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
        $this->assertTrue($decision->allows(ConsentCategory::Necessary));
    }

    public function test_without_the_signal_a_consent_to_analytics_stays_effective(): void
    {
        $cookie = $this->state()->encode(new ConsentChoice(['analytics' => true, 'marketing' => false], '2026-11'));

        $decision = $this->state()->decision($this->request($cookie));

        $this->assertTrue($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    public function test_the_signal_is_detected_only_with_the_value_one(): void
    {
        $this->assertTrue($this->state()->globalPrivacyControl($this->request(null, ['Sec-GPC' => '1'])));
        $this->assertFalse($this->state()->globalPrivacyControl($this->request(null, ['Sec-GPC' => '0'])));
        $this->assertFalse($this->state()->globalPrivacyControl($this->request()));
    }

    public function test_the_necessary_category_and_unknown_keys_cannot_be_changed_by_the_cookie(): void
    {
        $raw = (string) json_encode([
            'version' => '2026-11',
            'categories' => ['necessary' => false, 'tracking' => true, 'analytics' => true],
            'decided_at' => now()->toIso8601String(),
        ]);

        $request = $this->request($raw);

        $this->assertTrue($this->state()->allows($request, ConsentCategory::Necessary));
        $this->assertTrue($this->state()->allows($request, ConsentCategory::Analytics));
        $this->assertFalse($this->state()->allows($request, ConsentCategory::Marketing));
    }

    private function state(): ConsentState
    {
        return $this->app->make(ConsentState::class);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function request(?string $cookie = null, array $headers = []): Request
    {
        $request = Request::create('/');

        if ($cookie !== null) {
            $request->cookies->set($this->state()->cookieName(), $cookie);
        }

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }
}
