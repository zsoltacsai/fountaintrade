<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SaleQuoteTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{0: list<array<string, string>>, 1: string, 2: string|null}>
     */
    public static function carts(): iterable
    {
        yield 'single net line, card' => [[
            ['quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'standard', 'price_basis' => 'net'],
        ], 'card', null];

        yield 'gross prices and fractional quantities, card' => [[
            ['quantity' => '2.5', 'unit_price' => '399', 'vat_rate_code' => 'standard', 'price_basis' => 'gross'],
            ['quantity' => '0.333', 'unit_price' => '1249', 'vat_rate_code' => 'reduced_1', 'price_basis' => 'gross'],
            ['quantity' => '3', 'unit_price' => '77', 'vat_rate_code' => 'reduced_2', 'price_basis' => 'net'],
        ], 'card', null];

        yield 'cash with rounding and change' => [[
            ['quantity' => '3', 'unit_price' => '333', 'vat_rate_code' => 'standard', 'price_basis' => 'gross'],
            ['quantity' => '1', 'unit_price' => '1', 'vat_rate_code' => 'reduced_2', 'price_basis' => 'gross'],
        ], 'cash', '5000'];

        yield 'comma quantity' => [[
            ['quantity' => '1,5', 'unit_price' => '10.50', 'vat_rate_code' => 'standard', 'price_basis' => 'net'],
        ], 'card', null];
    }

    /**
     * @param  list<array<string, string>>  $lines
     */
    #[DataProvider('carts')]
    public function test_the_quote_equals_what_the_checkout_records(array $lines, string $method, ?string $cash): void
    {
        [$tenantId, $manager, $locationId] = $this->till();

        $quote = $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => $method, 'cash_received' => $cash, 'lines' => $lines])
            ->assertOk()
            ->json();

        $this->actingAs($manager)
            ->post(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => $method,
                'cash_received' => $cash,
                'lines' => array_map(static fn (array $line): array => [...$line, 'description' => 'Item'], $lines),
            ]))
            ->assertSessionHasNoErrors();

        $sale = Sale::withoutTenantScope()->with('lines')->where('tenant_id', $tenantId)->firstOrFail();

        $this->assertSame($sale->net_total, $quote['net_total']);
        $this->assertSame($sale->vat_total, $quote['vat_total']);
        $this->assertSame($sale->gross_total, $quote['gross_total']);
        $this->assertSame($sale->rounding_total, $quote['rounding_total']);
        $this->assertSame($sale->change_total, $quote['change_total']);
        $this->assertSame($sale->paid_total, $quote['paid_total']);
        $this->assertCount($sale->lines->count(), $quote['lines']);

        foreach ($sale->lines->values() as $index => $line) {
            $this->assertSame($line->gross_total, $quote['lines'][$index]['gross_total']);
            $this->assertSame($line->vat_total, $quote['lines'][$index]['vat_total']);
        }

        $this->assertSame($sale->vat_total, array_sum(array_column($quote['vat_breakdown'], 'vat_total')));
    }

    public function test_a_comma_decimal_price_is_accepted(): void
    {
        [, $manager] = $this->till();

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [
                ['quantity' => '2', 'unit_price' => '10,50', 'vat_rate_code' => 'standard', 'price_basis' => 'net'],
            ]])
            ->assertOk()
            ->assertJsonPath('net_total', 22);
    }

    public function test_an_empty_cart_quotes_to_zero(): void
    {
        [, $manager] = $this->till();

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'cash', 'lines' => []])
            ->assertOk()
            ->assertJsonPath('gross_total', 0)
            ->assertJsonPath('cash_short', false)
            ->assertJsonCount(0, 'lines');
    }

    public function test_cash_below_the_payable_amount_is_flagged(): void
    {
        [, $manager] = $this->till();

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), [
                'payment_method' => 'cash',
                'cash_received' => '500',
                'lines' => [['quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'standard', 'price_basis' => 'gross']],
            ])
            ->assertOk()
            ->assertJsonPath('cash_short', true)
            ->assertJsonPath('change_total', 0);
    }

    public function test_an_invalid_line_is_rejected(): void
    {
        [, $manager] = $this->till();

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [
                ['quantity' => '0', 'unit_price' => '1000', 'vat_rate_code' => 'standard'],
            ]])
            ->assertStatus(422);

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [
                ['quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'no_such_rate'],
            ]])
            ->assertStatus(422);

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), ['payment_method' => 'card', 'lines' => [
                ['quantity' => '1', 'unit_price' => 'abc', 'vat_rate_code' => 'standard'],
            ]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lines.0.unit_price');
    }

    /**
     * @return array{0: int, 1: User, 2: int}
     */
    private function till(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Premium);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.barcode-sale');

        return [$tenantId, $manager, $locationId];
    }
}
