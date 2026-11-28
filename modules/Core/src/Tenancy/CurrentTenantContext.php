<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;

final class CurrentTenantContext implements ManagesTenantContext, TenantContext
{
    private ?string $tenantId = null;

    /** @var list<string|null> */
    private array $stack = [];

    public function currentTenantId(): ?string
    {
        return $this->tenantId;
    }

    public function exists(string $tenantId): bool
    {
        if ($tenantId === '' || ! ctype_digit($tenantId)) {
            return false;
        }

        return Tenant::query()->whereKey((int) $tenantId)->exists();
    }

    public function set(int|string|null $tenantId): void
    {
        if ($tenantId === null) {
            $this->tenantId = null;

            return;
        }

        $normalized = (string) $tenantId;
        $this->tenantId = $normalized === '' ? null : $normalized;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    public function push(int|string|null $tenantId): void
    {
        $this->stack[] = $this->tenantId;
        $this->set($tenantId);
    }

    public function pop(): void
    {
        if ($this->stack === []) {
            $this->tenantId = null;

            return;
        }

        $this->tenantId = array_pop($this->stack);
    }

    public function runAs(int|string|null $tenantId, Closure $callback): mixed
    {
        $this->push($tenantId);

        try {
            return $callback();
        } finally {
            $this->pop();
        }
    }

    public function forEachTenant(Closure $callback, ?array $statuses = null): void
    {
        $allowed = array_map(
            static fn (TenantStatus $status): string => $status->value,
            $statuses ?? [TenantStatus::Active, TenantStatus::Trial],
        );

        if ($allowed === []) {
            return;
        }

        Tenant::query()
            ->whereIn('status', $allowed)
            ->orderBy('id')
            ->chunkById(100, function (Collection $tenants) use ($callback): void {
                foreach ($tenants as $tenant) {
                    $this->runAs((string) $tenant->id, static fn (): mixed => $callback((string) $tenant->id));
                }
            });
    }
}
