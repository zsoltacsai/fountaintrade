<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class PriceChangeOverview
{
    public function __construct(
        private PriceChangeFlag $flag,
        private ManagesTenantContext $tenants,
    ) {}

    /**
     * @return array{old: string, new: string, effective_at: string}|null
     */
    public function pending(int $tenantId, string $locale): ?array
    {
        if (! $this->flag->enabled()) {
            return null;
        }

        $notice = $this->tenants->runAs($tenantId, static fn (): ?PriceChangeNotice => PriceChangeNotice::query()
            ->where('status', PriceChangeNotice::NOTIFIED)
            ->where('effective_at', '>', now()->subDay())
            ->orderBy('effective_at')
            ->first());

        if (! $notice instanceof PriceChangeNotice) {
            return null;
        }

        return [
            'old' => Money::ofMinor($notice->old_amount_minor, $notice->currency)->format($locale),
            'new' => Money::ofMinor($notice->new_amount_minor, $notice->currency)->format($locale),
            'effective_at' => $notice->effective_at->toIso8601String(),
        ];
    }
}
