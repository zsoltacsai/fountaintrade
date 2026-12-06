<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Inventory\Contracts\StockLedger;
use Tests\TestCase;

final class StockLedgerScopeTest extends TestCase
{
    public function test_the_stock_ledger_is_rebuilt_after_the_scope_is_reset(): void
    {
        $first = $this->app->make(StockLedger::class);

        $this->assertSame($first, $this->app->make(StockLedger::class));

        $this->app->forgetScopedInstances();

        $this->assertNotSame($first, $this->app->make(StockLedger::class));
    }
}
