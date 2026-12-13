<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Security;

interface HostResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $host): array;
}
