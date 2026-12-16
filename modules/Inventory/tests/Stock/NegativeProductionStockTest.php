<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Stock;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\NegativeProductionStockPolicy;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;
use Throwable;

final class NegativeProductionStockTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    private StockLedger $ledger;

    private stdClass $policy;

    private int $locationId;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($tenantId)->id;
        [$this->productId] = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->policy = new stdClass;
        $this->policy->allow = true;
        $state = $this->policy;
        $this->app->instance(NegativeProductionStockPolicy::class, new class($state) implements NegativeProductionStockPolicy
        {
            public function __construct(private readonly stdClass $state) {}

            public function allowed(): bool
            {
                return $this->state->allow === true;
            }
        });
        $this->ledger = $this->app->make(StockLedger::class);
        $this->move('3', StockMovementReason::Receipt, false);
    }

    public function test_a_consumption_goes_negative_only_with_the_production_permission_and_is_flagged(): void
    {
        $this->assertRejected(fn () => $this->move('-5', StockMovementReason::ProductionConsumption, false), InsufficientStock::class);
        $this->assertSame('3.000', $this->level());

        $within = $this->move('-2', StockMovementReason::ProductionConsumption, true);
        $this->assertFalse($within->resultedNegative);

        $below = $this->move('-4', StockMovementReason::ProductionConsumption, true);
        $this->assertTrue($below->resultedNegative);
        $this->assertSame('-3.000', $this->level());
    }

    public function test_a_reversal_may_go_negative_with_the_permission(): void
    {
        $this->assertRejected(fn () => $this->move('-5', StockMovementReason::ProductionReversal, false), InsufficientStock::class);

        $reversal = $this->move('-5', StockMovementReason::ProductionReversal, true);

        $this->assertTrue($reversal->resultedNegative);
        $this->assertSame('-2.000', $this->level());
    }

    public function test_the_ledger_refuses_the_flag_while_the_tenant_policy_is_off(): void
    {
        $this->policy->allow = false;

        foreach ([StockMovementReason::ProductionConsumption, StockMovementReason::ProductionReversal] as $reason) {
            $this->assertRejected(fn () => $this->move('-1', $reason, true), InvalidStockMovement::class);
        }

        $this->assertSame('3.000', $this->level());
    }

    public function test_without_the_flag_the_policy_alone_never_allows_negative_stock(): void
    {
        $this->assertRejected(fn () => $this->move('-5', StockMovementReason::ProductionConsumption, false), InsufficientStock::class);
        $this->assertSame('3.000', $this->level());
    }

    #[DataProvider('forbiddenReasons')]
    public function test_every_other_reason_refuses_the_production_permission(StockMovementReason $reason, string $quantity): void
    {
        $this->assertRejected(fn () => $this->move($quantity, $reason, true), InvalidStockMovement::class);
        $this->assertSame('3.000', $this->level());
    }

    /**
     * @return array<string, array{0: StockMovementReason, 1: string}>
     */
    public static function forbiddenReasons(): array
    {
        return [
            'production output' => [StockMovementReason::ProductionOutput, '1'],
            'channel sale' => [StockMovementReason::ChannelSale, '-1'],
            'channel return' => [StockMovementReason::ChannelReturn, '1'],
            'issue' => [StockMovementReason::Issue, '-5'],
            'receipt' => [StockMovementReason::Receipt, '1'],
        ];
    }

    public function test_an_ordinary_movement_is_not_flagged(): void
    {
        $this->assertFalse($this->move('-1', StockMovementReason::Issue, false)->resultedNegative);
    }

    private function move(string $quantity, StockMovementReason $reason, bool $allowNegativeProduction): StockMovementData
    {
        return $this->ledger->record(new StockMovementInput($this->locationId, $this->productId, $quantity, $reason, allowNegativeProduction: $allowNegativeProduction));
    }

    private function level(): ?string
    {
        return $this->ledger->level($this->locationId, $this->productId)?->quantity;
    }

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRejected(callable $action, string $exception): void
    {
        try {
            $action();
        } catch (Throwable $caught) {
            $this->assertInstanceOf($exception, $caught);

            return;
        }

        $this->fail('Expected '.$exception);
    }
}
