<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\PrivateApi\PrivateApiIssueLimiter;
use FountainTrade\Invoicing\PrivateApi\PrivateApiPrincipal;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class PrivateApiIssueLimiterTest extends TestCase
{
    public function test_a_claim_counts_the_attempt_and_stops_at_the_daily_limit(): void
    {
        $limiter = $this->app->make(PrivateApiIssueLimiter::class);
        $principal = $this->principal(2);

        $this->assertNull($limiter->claim($principal));
        $this->assertNull($limiter->claim($principal));
        $this->assertGreaterThanOrEqual(1, $limiter->claim($principal));
    }

    public function test_a_claim_waits_for_the_lock_instead_of_counting_beside_it(): void
    {
        $limiter = $this->app->make(PrivateApiIssueLimiter::class);
        $principal = $this->principal(5);
        $held = Cache::lock('private-api-issue-claim:grant:'.$principal->grantId, 30);
        $this->assertTrue($held->get());

        try {
            $this->assertSame(1, $limiter->claim($principal));
        } finally {
            $held->release();
        }

        $this->assertNull($limiter->claim($principal));
    }

    private function principal(int $dailyLimit): PrivateApiPrincipal
    {
        return new PrivateApiPrincipal(
            grantId: 9001,
            tokenId: 1,
            keyId: 'key',
            tenantId: 1,
            userId: 1,
            clientKey: 'client',
            scopes: [],
            dailyIssueLimit: $dailyLimit,
            tokenExpiresAt: CarbonImmutable::now()->addDay(),
            currency: 'HUF',
        );
    }
}
