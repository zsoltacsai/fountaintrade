<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Audit;

final readonly class AuditPage
{
    /**
     * @param  list<AuditRecord>  $records
     */
    public function __construct(
        public array $records,
        public int $page,
        public int $perPage,
        public bool $hasMore,
    ) {}
}
