<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

interface ConnectionDirectory
{
    /**
     * @return list<ConnectionSummary>
     */
    public function all(): array;

    public function find(int $id): ?ConnectionSummary;
}
