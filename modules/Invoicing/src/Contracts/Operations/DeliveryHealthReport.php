<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Operations;

final readonly class DeliveryHealthReport
{
    /**
     * @param  list<TenantDeliveryHealth>  $tenants
     */
    public function __construct(
        public int $handedOver,
        public int $delivered,
        public int $bounced,
        public int $complained,
        public array $tenants,
    ) {}

    public function bounceRatePercent(): ?float
    {
        return $this->handedOver === 0 ? null : round(($this->bounced + $this->complained) * 100 / $this->handedOver, 1);
    }
}
