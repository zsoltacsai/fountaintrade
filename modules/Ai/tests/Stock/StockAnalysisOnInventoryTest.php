<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Stock;

use FountainTrade\Ai\Stock\FindingKind;
use FountainTrade\Ai\Stock\FindingSeverity;
use FountainTrade\Ai\Stock\StockAnalyzer;
use FountainTrade\Ai\Stock\StockFinding;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolOutcome;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StockAnalysisOnInventoryTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
    }

    private function consume(int $tenantId, int $productId): void
    {
        $locationId = $this->locationOf($tenantId);

        $this->app->make(ManagesTenantContext::class)->runAs($tenantId, function () use ($locationId, $productId): void {
            $ledger = $this->app->make(StockLedger::class);

            foreach ([[25, '60.000', StockMovementReason::Receipt], [3, '-20.000', StockMovementReason::Issue], [2, '-20.000', StockMovementReason::Issue], [1, '-18.000', StockMovementReason::Issue]] as [$daysAgo, $quantity, $reason]) {
                $this->travelTo(now()->subDays($daysAgo));
                $ledger->record(new StockMovementInput($locationId, $productId, $quantity, $reason));
                $this->travelBack();
            }
        });
    }

    public function test_the_rules_read_the_real_ledger_and_the_consumption_makes_the_product_run_out_soon(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $productId = $this->product($tenantId, 'RUN-OUT');
        $this->consume($tenantId, $productId);

        $analysis = $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn () => $this->app->make(StockAnalyzer::class)->analyze());
        $soon = array_values(array_filter($analysis->findings, static fn (StockFinding $finding): bool => $finding->kind === FindingKind::SoonOutOfStock && $finding->productId === $productId));

        $this->assertCount(1, $soon);
        $this->assertSame(FindingSeverity::Critical, $soon[0]->severity);
        $this->assertSame('2.000', $soon[0]->metrics['quantity']);
    }

    public function test_the_analysis_never_includes_the_stock_of_another_tenant(): void
    {
        [$ownTenant] = $this->tenantWithMember();
        [$otherTenant] = $this->tenantWithMember();
        $foreignProduct = $this->product($otherTenant, 'FOREIGN');
        $this->stock($otherTenant, $foreignProduct, '-9.000');
        $this->stock($ownTenant, $this->product($ownTenant, 'OWN'), '-1.000');

        $analysis = $this->app->make(ManagesTenantContext::class)->runAs($ownTenant, fn () => $this->app->make(StockAnalyzer::class)->analyze());

        $this->assertCount(1, $analysis->findings);
        $this->assertNotContains($foreignProduct, array_map(static fn (StockFinding $finding): int => $finding->productId, $analysis->findings));
    }

    public function test_the_tool_filters_by_kind_and_refuses_an_unknown_kind(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->stock($tenantId, $this->product($tenantId, 'NEG'), '-1.500');
        $runner = $this->app->make(ToolRunner::class);
        $principal = new Principal($user->id, $tenantId);

        $negative = $runner->run($principal, 'stock_findings', ['kinds' => ['negative_stock'], 'limit' => 5]);
        $dead = $runner->run($principal, 'stock_findings', ['kinds' => ['dead_stock']]);
        $unknown = $runner->run($principal, 'stock_findings', ['kinds' => ['everything']]);

        $this->assertSame(ToolOutcome::Ok, $negative->outcome);
        $this->assertSame(['negative_stock'], array_unique(array_column($negative->rows, 'kind')));
        $this->assertSame([], $dead->rows);
        $this->assertSame(ToolOutcome::Invalid, $unknown->outcome);
    }
}
