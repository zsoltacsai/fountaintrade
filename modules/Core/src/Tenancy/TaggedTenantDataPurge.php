<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Contracts\Container\Container;

final readonly class TaggedTenantDataPurge implements TenantDataPurge
{
    public function __construct(private Container $container) {}

    /**
     * @return array<string, int>
     */
    public function purge(int $tenantId): array
    {
        $purgers = [];

        foreach ($this->container->tagged(TenantDataPurger::TAG) as $purger) {
            if ($purger instanceof TenantDataPurger) {
                $purgers[] = $purger;
            }
        }

        $removed = [];

        foreach (array_reverse($purgers) as $purger) {
            $removed[$purger->module()] = ($removed[$purger->module()] ?? 0) + $purger->purge($tenantId);
        }

        return $removed;
    }
}
