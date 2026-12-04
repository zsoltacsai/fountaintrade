<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Receipts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReceiptIdentifiersTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_sale_return_and_storno_carry_receipt_numbers_together_with_line_vat_identity(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $firstSale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->cardSalePayload($locationId, '2'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000001');
        $firstSaleId = (int) $firstSale->json('sale.id');
        $firstLineId = (int) $firstSale->json('sale.lines.0.id');

        $return = $this->actingAs($manager)
            ->postJson(route('pos.returns.store', ['sale' => $firstSaleId]), [
                'refund_method' => 'card',
                'lines' => [['sale_line_id' => $firstLineId, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('return.receipt_number', 'FT-000002')
            ->assertJsonPath('return.sale_id', $firstSaleId);

        $secondSale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->cardSalePayload($locationId, '1'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000003');
        $secondSaleId = (int) $secondSale->json('sale.id');

        $storno = $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $secondSaleId]), ['refund_method' => 'card'])
            ->assertCreated()
            ->assertJsonPath('return.type', 'storno')
            ->assertJsonPath('return.receipt_number', 'FT-000004')
            ->assertJsonPath('return.sale_id', $secondSaleId);

        $sales = $this->app->make(SaleDirectory::class);
        $returns = $this->app->make(ReturnDirectory::class);

        $sale = $sales->find($firstSaleId);
        $this->assertNotNull($sale);
        $this->assertSame('FT-000001', $sale->receiptNumber);
        $this->assertCount(1, $sale->lines);
        $this->assertSame('standard', $sale->lines[0]->vatRateCode);
        $this->assertSame(VatTreatment::Standard, $sale->lines[0]->vatTreatment);

        $partial = $returns->find((int) $return->json('return.id'));
        $this->assertNotNull($partial);
        $this->assertSame('FT-000002', $partial->receiptNumber);
        $this->assertSame($firstSaleId, $partial->saleId);
        $this->assertSame('standard', $partial->lines[0]->vatRateCode);
        $this->assertSame(VatTreatment::Standard, $partial->lines[0]->vatTreatment);
        $this->assertSame($firstLineId, $partial->lines[0]->saleLineId);

        $cancelled = $returns->find((int) $storno->json('return.id'));
        $this->assertNotNull($cancelled);
        $this->assertSame('FT-000004', $cancelled->receiptNumber);
        $this->assertSame($secondSaleId, $cancelled->saleId);
        $this->assertSame('standard', $cancelled->lines[0]->vatRateCode);

        $this->assertSame(
            ['FT-000001', 'FT-000002', 'FT-000003', 'FT-000004'],
            collect(DB::table('pos_sales')->pluck('receipt_number'))
                ->merge(DB::table('pos_returns')->pluck('receipt_number'))
                ->sort()
                ->values()
                ->all(),
        );
        $this->assertSame(5, (int) DB::table('pos_document_sequences')->where('tenant_id', $tenantId)->value('next_number'));
        $this->assertCount(2, $returns->between(CarbonImmutable::today(), CarbonImmutable::today()));
    }

    public function test_receipt_number_sequences_are_independent_per_tenant(): void
    {
        [$firstTenantId, $firstManager] = $this->tenantWithMember(SystemRole::Manager);
        $firstLocationId = $this->createLocation($firstTenantId);
        $this->actAsTenant($firstTenantId);

        $this->actingAs($firstManager)
            ->postJson(route('pos.store'), $this->cardSalePayload($firstLocationId, '1'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000001');

        [$secondTenantId, $secondManager] = $this->tenantWithMember(SystemRole::Manager);
        $secondLocationId = $this->createLocation($secondTenantId);
        $this->actAsTenant($secondTenantId);

        $this->actingAs($secondManager)
            ->postJson(route('pos.store'), $this->cardSalePayload($secondLocationId, '1'))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-000001');

        $this->assertSame(2, (int) DB::table('pos_document_sequences')->where('tenant_id', $firstTenantId)->value('next_number'));
        $this->assertSame(2, (int) DB::table('pos_document_sequences')->where('tenant_id', $secondTenantId)->value('next_number'));
    }

    /**
     * @return array<string, mixed>
     */
    private function cardSalePayload(int $locationId, string $quantity): array
    {
        return $this->salePayload($locationId, [
            'payment_method' => 'card',
            'cash_received' => null,
            'lines' => [[
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => $quantity,
                'unit_price' => '1000',
                'vat_rate_code' => 'standard',
            ]],
        ]);
    }
}
