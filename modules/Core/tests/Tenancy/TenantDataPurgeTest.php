<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TenantDataPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_purgers_run_dependents_first_and_report_counts_per_module(): void
    {
        $log = new \ArrayObject;
        $this->app->instance('test.purger.a', $this->purger('alpha', 2, $log));
        $this->app->instance('test.purger.b', $this->purger('beta', 5, $log));
        $this->app->tag(['test.purger.a', 'test.purger.b'], TenantDataPurger::TAG);

        $removed = $this->app->make(TenantDataPurge::class)->purge(7);

        $this->assertSame(['beta:7', 'alpha:7'], $log->getArrayCopy());
        $this->assertSame(2, $removed['alpha']);
        $this->assertSame(5, $removed['beta']);
    }

    /**
     * @param  \ArrayObject<int, string>  $log
     */
    private function purger(string $module, int $count, \ArrayObject $log): TenantDataPurger
    {
        return new readonly class($module, $count, $log) implements TenantDataPurger
        {
            /**
             * @param  \ArrayObject<int, string>  $log
             */
            public function __construct(private string $module, private int $count, private \ArrayObject $log) {}

            public function module(): string
            {
                return $this->module;
            }

            public function purge(int $tenantId): int
            {
                $this->log[] = $this->module.':'.$tenantId;

                return $this->count;
            }
        };
    }
}
