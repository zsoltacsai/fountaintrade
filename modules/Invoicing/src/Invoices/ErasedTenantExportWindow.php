<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleStatus;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleType;

final readonly class ErasedTenantExportWindow
{
    public const string NOT_ERASED = 'not_erased';

    public const string PLATFORM_TENANT = 'platform_tenant';

    public const string WINDOW_ELAPSED = 'window_elapsed';

    public function __construct(
        private TenantInvoiceRetention $window,
        private PlatformInvoiceRetention $platform,
        private TenantLifecycle $lifecycle,
    ) {}

    public function problem(): ?string
    {
        return $this->window->problem() ?? $this->platform->problem();
    }

    public function completedAt(int $tenantId): ?CarbonImmutable
    {
        foreach ($this->lifecycle->forTenant($tenantId) as $request) {
            if ($request->type === TenantLifecycleType::Deletion && $request->status === TenantLifecycleStatus::Completed && $request->completedAt !== null) {
                return $request->completedAt;
            }
        }

        return null;
    }

    public function refusal(int $tenantId, CarbonImmutable $now): ?string
    {
        $problem = $this->problem();

        if ($problem !== null) {
            return $problem;
        }

        if ($this->platform->isPlatformTenant($tenantId)) {
            return self::PLATFORM_TENANT;
        }

        $completedAt = $this->completedAt($tenantId);

        if ($completedAt === null) {
            return self::NOT_ERASED;
        }

        return $completedAt->addDays($this->window->exportWindowDays())->greaterThan($now) ? null : self::WINDOW_ELAPSED;
    }
}
