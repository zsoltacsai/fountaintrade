<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Http;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class ApiHardeningTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_device_api_limiter_also_counts_per_address_so_rotating_tokens_do_not_reset_it(): void
    {
        $limiter = RateLimiter::limiter('pos-api');
        $this->assertNotNull($limiter);

        $first = $this->limitsFor($limiter, 'token-one', '203.0.113.7');
        $second = $this->limitsFor($limiter, 'token-two', '203.0.113.7');

        $this->assertCount(2, $first);
        $this->assertNotSame($first[0]->key, $second[0]->key);
        $this->assertSame($first[1]->key, $second[1]->key);
        $this->assertStringContainsString('203.0.113.7', (string) $first[1]->key);
    }

    public function test_a_closing_preview_range_beyond_the_limit_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['from' => '2026-01-01', 'to' => '2026-12-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->actingAs($manager)
            ->getJson(route('pos.closings.index', ['from' => '2026-11-01', 'to' => '2026-12-01']))
            ->assertOk();
    }

    public function test_the_pos_pages_need_the_pos_entitlement(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->delete();
        $this->app->make(Entitlements::class)->forget($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('pos.closings.index'))->assertForbidden();
        $this->actingAs($manager)->getJson(route('pos.settings.edit'))->assertForbidden();
    }

    /**
     * @return list<Limit>
     */
    private function limitsFor(callable $limiter, string $token, string $address): array
    {
        $request = Request::create('/api/v1/pos/ping', 'GET', server: ['REMOTE_ADDR' => $address]);
        $request->headers->set('Authorization', 'Bearer '.$token);

        $limits = $limiter($request);
        $this->assertIsArray($limits);

        return array_values($limits);
    }
}
