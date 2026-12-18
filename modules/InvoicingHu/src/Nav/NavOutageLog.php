<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOpenOutage;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOutage;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use Illuminate\Support\Facades\DB;

final readonly class NavOutageLog
{
    private const string TABLE = 'invoicinghu_nav_outages';

    public function started(NavEnvironment $environment, ?int $tenantId, string $scopeKey, CarbonImmutable $at): void
    {
        $exists = DB::table(self::TABLE)->where('scope_key', $scopeKey)->whereNull('ended_at')->exists();

        if ($exists) {
            return;
        }

        DB::table(self::TABLE)->insert([
            'environment' => $environment->value,
            'tenant_id' => $tenantId,
            'scope_key' => $scopeKey,
            'started_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    public function ended(string $scopeKey, CarbonImmutable $at): void
    {
        DB::table(self::TABLE)->where('scope_key', $scopeKey)->whereNull('ended_at')->update(['ended_at' => $at, 'updated_at' => $at]);
    }

    /**
     * @param  callable(string): bool  $isOpen
     * @return list<AuthorityOpenOutage>
     */
    public function open(callable $isOpen): array
    {
        $rows = DB::table(self::TABLE)->whereNull('ended_at')->orderBy('started_at')->get(['environment', 'tenant_id', 'scope_key', 'started_at']);
        $open = [];

        foreach ($rows as $row) {
            if ($isOpen((string) $row->scope_key)) {
                $open[] = new AuthorityOpenOutage((string) $row->environment, $row->tenant_id === null ? null : (int) $row->tenant_id, CarbonImmutable::parse($row->started_at));
            }
        }

        return $open;
    }

    /**
     * @param  callable(string): bool  $isOpen
     * @return list<AuthorityOutage>
     */
    public function since(NavEnvironment $environment, int $tenantId, CarbonImmutable $since, callable $isOpen, CarbonImmutable $now): array
    {
        $rows = DB::table(self::TABLE)
            ->where('environment', $environment->value)
            ->where(static function ($query) use ($tenantId): void {
                $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            })
            ->where(static function ($query) use ($since): void {
                $query->whereNull('ended_at')->orWhere('ended_at', '>=', $since);
            })
            ->orderBy('started_at')
            ->get(['id', 'tenant_id', 'scope_key', 'started_at', 'ended_at']);

        $outages = [];

        foreach ($rows as $row) {
            $endedAt = $row->ended_at === null ? null : CarbonImmutable::parse($row->ended_at);

            if ($endedAt === null && ! $isOpen((string) $row->scope_key)) {
                $this->ended((string) $row->scope_key, $now);
                $endedAt = $now;
            }

            $outages[] = new AuthorityOutage(CarbonImmutable::parse($row->started_at), $endedAt, $row->tenant_id === null ? null : (int) $row->tenant_id);
        }

        return $outages;
    }
}
