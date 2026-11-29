<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

final readonly class PermissionPruneResult
{
    /**
     * @param  list<string>  $pruned
     * @param  array<string, string>  $deferred
     * @param  list<string>  $unmarked
     */
    public function __construct(
        public array $pruned,
        public array $deferred,
        public array $unmarked,
    ) {}
}
