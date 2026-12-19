<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use Closure;
use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class PriceChangeClaim
{
    private const int LOCK_SECONDS = 300;

    public function __construct(private ManagesTenantContext $tenants) {}

    /**
     * @template TResult
     *
     * @param  Closure(PriceChangeNotice): TResult  $work
     * @return TResult|null
     */
    public function run(PriceChangeNotice $notice, string $status, Closure $work): mixed
    {
        $lock = Cache::lock('billing:price-change:'.$notice->id, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            $fresh = $this->tenants->runAs($notice->tenant_id, static fn (): ?PriceChangeNotice => DB::transaction(static fn (): ?PriceChangeNotice => PriceChangeNotice::query()->lockForUpdate()->find($notice->id)));

            if (! $fresh instanceof PriceChangeNotice || $fresh->status !== $status) {
                return null;
            }

            return $work($fresh);
        } finally {
            $lock->release();
        }
    }
}
