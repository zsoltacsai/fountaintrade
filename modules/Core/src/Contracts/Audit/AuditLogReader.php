<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

interface AuditLogReader
{
    public function search(AuditFilter $filter, int $page = 1, int $perPage = 25): AuditPage;

    /**
     * @return list<string>
     */
    public function actions(): array;
}
