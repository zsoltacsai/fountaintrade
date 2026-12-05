<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PosDisplayTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function localizedFieldNames(): iterable
    {
        yield 'hu' => ['hu', 'egységár', 'mennyiség'];
        yield 'en' => ['en', 'unit price', 'quantity'];
    }

    #[DataProvider('localizedFieldNames')]
    public function test_line_validation_messages_use_translated_field_names_instead_of_array_keys(string $locale, string $unitPrice, string $quantity): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $payload = $this->salePayload($locationId, [
            'payment_method' => 'card',
            'cash_received' => null,
            'lines' => [
                ['product_sku' => null, 'description' => 'Valid', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'standard'],
                ['product_sku' => null, 'description' => 'Broken', 'quantity' => 'abc', 'unit_price' => 'x', 'vat_rate_code' => 'standard'],
            ],
        ]);

        $response = $this->actingAs($manager)
            ->withSession(['locale' => $locale])
            ->postJson(route('pos.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.1.unit_price', 'lines.1.quantity']);

        $errors = $response->json('errors');
        $unitPriceMessage = (string) $errors['lines.1.unit_price'][0];
        $quantityMessage = (string) $errors['lines.1.quantity'][0];

        $this->assertStringContainsString($unitPrice, $unitPriceMessage);
        $this->assertStringContainsString($quantity, $quantityMessage);

        foreach ([$unitPriceMessage, $quantityMessage] as $message) {
            $this->assertStringNotContainsString('lines.', $message);
            $this->assertStringNotContainsString('unit_price', $message);
        }
    }

    public function test_sale_and_return_dates_are_formatted_for_the_active_language_not_as_raw_iso_strings(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 15:30:00', 'UTC'));

        $sale = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId, [
                'payment_method' => 'card',
                'cash_received' => null,
                'lines' => [['product_sku' => null, 'description' => 'Manual line', 'quantity' => '2', 'unit_price' => '1000', 'vat_rate_code' => 'standard']],
            ]))
            ->assertCreated();
        $saleId = (int) $sale->json('sale.id');
        $this->actingAs($manager)
            ->postJson(route('pos.returns.storno', ['sale' => $saleId]), ['refund_method' => 'card'])
            ->assertCreated();

        $this->actingAs($manager)->withSession(['locale' => 'hu'])->get(route('pos.sales.show', ['sale' => $saleId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.completed_at_formatted', fn (string $value): bool => str_contains($value, '2026. dec. 4.') && str_contains($value, '15:30'))
                ->where('sale.completed_at', '2026-12-04T15:30:00+00:00')
                ->where('returns.0.returned_at_formatted', fn (string $value): bool => str_contains($value, '2026. dec. 4.')));

        $this->actingAs($manager)->withSession(['locale' => 'en'])->get(route('pos.sales.show', ['sale' => $saleId]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.completed_at_formatted', fn (string $value): bool => str_contains($value, 'Dec 4, 2026')));

        $this->actingAs($manager)->withSession(['locale' => 'hu'])->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sales.0.completed_at_formatted', fn (string $value): bool => ! str_contains($value, 'T') && str_contains($value, '2026. dec. 4.')));
    }
}
