<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Quota;

use Closure;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderVolume;
use Illuminate\Support\Facades\DB;

final readonly class OwnInvoiceQuota
{
    public const string PROVIDER_CODE = 'own';

    public function __construct(
        private TenantContext $tenants,
        private TenantTimezone $timezones,
        private Entitlements $entitlements,
        private InvoiceProviderVolume $volume,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(QuotaOutcome): T  $write
     * @return T
     *
     * @throws OwnInvoiceQuotaExceeded
     */
    public function admit(InvoiceOperation $operation, Closure $write): mixed
    {
        $tenantId = (int) $this->tenants->currentTenantId();

        return DB::transaction(function () use ($tenantId, $operation, $write): mixed {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');

            return $write($this->outcome($tenantId, $operation));
        });
    }

    private function outcome(int $tenantId, InvoiceOperation $operation): QuotaOutcome
    {
        $limit = $this->entitlements->limit((string) config('invoicing-own.quota.monthly_limit_key'));

        if ($limit === null || $operation !== InvoiceOperation::Issue) {
            return QuotaOutcome::Within;
        }

        $zone = $this->timezones->forTenant($tenantId);
        $start = now()->setTimezone($zone)->startOfMonth()->toImmutable();
        $appZone = (string) config('app.timezone');
        $used = $this->volume->issuedCount(self::PROVIDER_CODE, $start->setTimezone($appZone), $start->addMonth()->setTimezone($appZone));

        if ($used < $limit) {
            return QuotaOutcome::Within;
        }

        $hard = $limit * max(1, (int) config('invoicing-own.quota.hard_limit_multiple', 3));

        if ($used >= $hard) {
            throw new OwnInvoiceQuotaExceeded($hard, $used);
        }

        return QuotaOutcome::OverLimitWarning;
    }
}
