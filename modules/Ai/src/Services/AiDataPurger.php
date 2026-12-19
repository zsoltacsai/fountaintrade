<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\DB;

final readonly class AiDataPurger implements TenantDataPurger
{
    private const int CHUNK = 1000;

    private const array TABLES = [
        'ai_tool_calls',
        'ai_action_proposals',
    ];

    public function module(): string
    {
        return 'ai';
    }

    public function purge(int $tenantId): int
    {
        $removed = 0;

        foreach (self::TABLES as $table) {
            do {
                $deleted = DB::table($table)->where('tenant_id', $tenantId)->limit(self::CHUNK)->delete();
                $removed += $deleted;
            } while ($deleted > 0);
        }

        return $removed;
    }
}
