<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

interface AuditLog
{
    public function record(AuditEntry $entry): void;

    /**
     * @return list<AuditRecord>
     */
    public function recent(?int $tenantId = null, int $limit = 50): array;
}
