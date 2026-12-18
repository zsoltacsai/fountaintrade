<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Operations;

final readonly class TenantDeliveryHealth
{
    public function __construct(
        public int $tenantId,
        public int $handedOver,
        public int $bounced,
        public int $complained,
    ) {}
}
