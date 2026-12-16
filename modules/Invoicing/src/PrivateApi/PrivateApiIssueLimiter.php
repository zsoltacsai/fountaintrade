<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class PrivateApiIssueLimiter
{
    public function __construct(
        private RateLimiter $limiter,
        private ConfigRepository $config,
        private CacheFactory $cache,
    ) {}

    public function claim(PrivateApiPrincipal $principal): ?int
    {
        $repository = $this->cache->store();
        $store = $repository instanceof Repository ? $repository->getStore() : null;

        if (! $store instanceof LockProvider) {
            return $this->grant($principal);
        }

        try {
            return $store->lock('private-api-issue-claim:grant:'.$principal->grantId, 5)->block(3, fn (): ?int => $this->grant($principal));
        } catch (LockTimeoutException) {
            return 1;
        }
    }

    private function grant(PrivateApiPrincipal $principal): ?int
    {
        $retryAfter = $this->retryAfter($principal);

        if ($retryAfter === null) {
            $this->hit($principal);
        }

        return $retryAfter;
    }

    public function retryAfter(PrivateApiPrincipal $principal): ?int
    {
        $perMinute = (int) $this->config->get('invoicing.private_api.limits.issue_per_minute', 20);
        $minuteKey = $this->minuteKey($principal);
        $dayKey = $this->dayKey($principal);

        if ($this->limiter->tooManyAttempts($minuteKey, $perMinute)) {
            return max(1, $this->limiter->availableIn($minuteKey));
        }

        if ($this->limiter->tooManyAttempts($dayKey, $principal->dailyIssueLimit)) {
            return max(1, $this->limiter->availableIn($dayKey));
        }

        return null;
    }

    public function hit(PrivateApiPrincipal $principal): void
    {
        $this->limiter->hit($this->minuteKey($principal), 60);
        $this->limiter->hit($this->dayKey($principal), 86400);
    }

    private function minuteKey(PrivateApiPrincipal $principal): string
    {
        return 'private-api-issue:tenant:'.$principal->tenantId;
    }

    private function dayKey(PrivateApiPrincipal $principal): string
    {
        return 'private-api-issue-day:grant:'.$principal->grantId;
    }
}
