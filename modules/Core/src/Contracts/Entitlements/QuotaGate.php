<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use Closure;

interface QuotaGate
{
    /**
     * @template TResult
     *
     * @param  Closure(): int  $currentCount
     * @param  Closure(): TResult  $write
     * @return TResult
     *
     * @throws LimitExceeded
     */
    public function within(string $limitKey, Closure $currentCount, Closure $write, int $adding = 1): mixed;
}
