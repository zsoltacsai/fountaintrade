<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Core\Events\TenantAccessModeChanged;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;

final readonly class TenantAccessManager implements TenantAccess
{
    public function __construct(
        private DatabaseManager $database,
        private Dispatcher $events,
    ) {}

    public function mode(int $tenantId): TenantAccessMode
    {
        $mode = $this->database->table('core_tenant_access_modes')->where('tenant_id', $tenantId)->value('mode');

        return is_string($mode) ? (TenantAccessMode::tryFrom($mode) ?? TenantAccessMode::Full) : TenantAccessMode::Full;
    }

    public function set(int $tenantId, TenantAccessMode $mode, string $source, ?int $actorId = null): bool
    {
        $previous = $this->mode($tenantId);

        if ($previous === $mode) {
            return false;
        }

        $now = CarbonImmutable::now();

        $this->database->table('core_tenant_access_modes')->upsert(
            [[
                'tenant_id' => $tenantId,
                'mode' => $mode->value,
                'source' => $source,
                'changed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['tenant_id'],
            ['mode', 'source', 'changed_at', 'updated_at'],
        );

        $this->events->dispatch(new TenantAccessModeChanged($tenantId, $previous->value, $mode->value, $source, $actorId, $now));

        return true;
    }
}
