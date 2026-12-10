<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Privacy;

use FountainTrade\Billing\Payments\ProviderSubscriptionTerminator;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;

final readonly class BillingTenantData implements TenantDataEraser
{
    public const int PRIORITY = 10;

    public function __construct(private ProviderSubscriptionTerminator $terminator) {}

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        return new ErasureOutcome('billing', deleted: $this->terminator->terminate($tenantId));
    }
}
