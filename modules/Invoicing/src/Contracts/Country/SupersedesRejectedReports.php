<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface SupersedesRejectedReports
{
    public function supersedeRejected(int $tenantId, string $documentNumber): void;
}
