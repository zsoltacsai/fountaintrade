<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use Closure;

interface ManagesTenantContext
{
    public function set(int|string|null $tenantId): void;

    public function clear(): void;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(int|string|null $tenantId, Closure $callback): mixed;

    /**
     * @param  Closure(string): mixed  $callback
     * @param  list<TenantStatus>|null  $statuses
     */
    public function forEachTenant(Closure $callback, ?array $statuses = null): void;
}
