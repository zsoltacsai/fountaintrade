<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Sales\AmountLimit;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AmountLimitTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_decimal_comma_in_the_unit_price_and_the_cash_received_is_accepted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'cash_received' => '2000,00',
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Comma line',
                    'quantity' => '2,5',
                    'unit_price' => '400,40',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();

        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    #[DataProvider('malformedAmounts')]
    public function test_a_malformed_amount_is_a_validation_error_not_a_server_error(string $field, string $value): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $payload = $this->salePayload($locationId);

        if ($field === 'unit_price') {
            $payload['lines'][0]['unit_price'] = $value;
        } else {
            $payload['cash_received'] = $value;
        }

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field === 'unit_price' ? 'lines.0.unit_price' : 'cash_received');

        $this->assertSame(0, DB::table('pos_sales')->count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function malformedAmounts(): array
    {
        return [
            'price with thousands separator' => ['unit_price', '1.000,50'],
            'price with three decimals' => ['unit_price', '12,345'],
            'price with two separators' => ['unit_price', '1,2,3'],
            'price with letters' => ['unit_price', 'abc'],
            'cash with three decimals' => ['cash_received', '2000,123'],
            'cash with thousands separator' => ['cash_received', '2.000,00'],
            'cash with letters' => ['cash_received', 'ten'],
        ];
    }

    public function test_a_malformed_amount_that_bypasses_the_request_rules_is_an_invalid_sale(): void
    {
        $this->expectException(InvalidSale::class);

        AmountLimit::assertMajorFits('HUF', '1,2,3');
    }

    public function test_a_line_above_the_storable_amount_is_a_validation_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [[
                    'product_sku' => null,
                    'description' => 'Too much',
                    'quantity' => '5',
                    'unit_price' => '999999999',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, DB::table('pos_sales')->count());
    }

    public function test_the_quote_rejects_an_amount_above_the_storable_limit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Premium);
        $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.barcode-sale');

        $this->actingAs($manager)
            ->postJson(route('pos.quote'), [
                'payment_method' => 'card',
                'lines' => [[
                    'quantity' => '5',
                    'unit_price' => '999999999',
                    'vat_rate_code' => 'standard',
                ]],
            ])
            ->assertUnprocessable();
    }

    public function test_the_limit_follows_the_fraction_digits_of_the_currency(): void
    {
        AmountLimit::assertMajorFits('HUF', '2147483647');
        AmountLimit::assertMajorFits('EUR', '21474836.47');

        $this->expectException(InvalidSale::class);
        AmountLimit::assertMajorFits('EUR', '21474836.48');
    }

    public function test_a_product_of_price_and_quantity_above_the_limit_is_rejected(): void
    {
        AmountLimit::assertProductFits('HUF', '1000000', '2147');

        $this->expectException(InvalidSale::class);
        AmountLimit::assertProductFits('HUF', '1000000', '2148');
    }

    public function test_money_amounts_above_the_limit_are_rejected(): void
    {
        AmountLimit::assertMoneyFits(Money::ofMinor(AmountLimit::MAX_MINOR, 'EUR'), Money::ofMinor(-AmountLimit::MAX_MINOR, 'EUR'));

        $this->expectException(InvalidSale::class);
        AmountLimit::assertMoneyFits(Money::ofMinor(AmountLimit::MAX_MINOR + 1, 'EUR'));
    }
}
