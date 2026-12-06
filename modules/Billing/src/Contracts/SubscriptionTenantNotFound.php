<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use RuntimeException;

final class SubscriptionTenantNotFound extends RuntimeException
{
    public static function id(int $tenantId): self
    {
        return new self(sprintf('Unknown tenant [%d].', $tenantId));
    }
}
