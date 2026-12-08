<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Closure;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ConsentRegimeDefaultTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_workspace_under_an_opt_out_regime_defaults_to_allowed_without_a_decision(): void
    {
        $tenant = Tenant::create(['name' => 'Texas Store', 'country_code' => 'US']);

        $decision = $this->inTenant($tenant, fn () => $this->state()->decision($this->request()));

        $this->assertFalse($decision->decided());
        $this->assertTrue($decision->allows(ConsentCategory::Analytics));
        $this->assertTrue($decision->allows(ConsentCategory::Marketing));
    }

    public function test_the_signal_of_the_browser_overrides_the_opt_out_default(): void
    {
        $tenant = Tenant::create(['name' => 'Texas Store', 'country_code' => 'US']);

        $decision = $this->inTenant($tenant, fn () => $this->state()->decision($this->request(null, ['Sec-GPC' => '1'])));

        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    public function test_a_stored_refusal_beats_the_opt_out_default(): void
    {
        $tenant = Tenant::create(['name' => 'Texas Store', 'country_code' => 'US']);
        $cookie = $this->state()->encode(new ConsentChoice(['analytics' => false, 'marketing' => false], '2026-11'));

        $decision = $this->inTenant($tenant, fn () => $this->state()->decision($this->request($cookie)));

        $this->assertTrue($decision->decided());
        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    public function test_an_opt_in_regime_stays_strict(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);

        $decision = $this->inTenant($tenant, fn () => $this->state()->decision($this->request()));

        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    public function test_without_a_workspace_the_default_is_strict(): void
    {
        $decision = $this->state()->decision($this->request());

        $this->assertFalse($decision->allows(ConsentCategory::Analytics));
        $this->assertFalse($decision->allows(ConsentCategory::Marketing));
    }

    private function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        return $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, $callback);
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
