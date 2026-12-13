<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Concerns;

use FountainTrade\Channels\Security\HostResolver;

final class FakeHostResolver implements HostResolver
{
    public int $lookups = 0;

    /**
     * @param  array<string, list<string>>  $hosts
     */
    public function __construct(public array $hosts = []) {}

    public function resolve(string $host): array
    {
        $this->lookups++;

        return $this->hosts[$host] ?? [];
    }
}
