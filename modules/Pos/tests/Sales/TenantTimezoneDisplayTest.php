<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TenantTimezoneDisplayTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private const string INSTANT = '2026-07-01 22:30:00';

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_sale_dates_are_shown_in_the_tenant_timezone_while_storage_stays_utc(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->setTimezone($tenantId, 'America/New_York');
        $locationId = $this->createLocation($tenantId);
        $saleId = $this->createSale($tenantId, $locationId);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->getJson(route('pos.sales.show', ['sale' => $saleId]))->assertOk();

        $this->assertSame(
            $this->formatted('America/New_York'),
            $response->json('sale.completed_at_formatted'),
        );
        $this->assertNotSame($this->formatted('UTC'), $response->json('sale.completed_at_formatted'));
        $this->assertSame(
            self::INSTANT,
            DB::table('pos_sales')->where('id', $saleId)->value('completed_at'),
        );
    }

    public function test_a_tenant_without_a_profile_is_shown_in_budapest_time(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $locationId = $this->createLocation($tenantId);
        $saleId = $this->createSale($tenantId, $locationId);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($user)->getJson(route('pos.sales.show', ['sale' => $saleId]))->assertOk();

        $this->assertSame($this->formatted('Europe/Budapest'), $response->json('sale.completed_at_formatted'));
        $this->assertNotSame($this->formatted('UTC'), $response->json('sale.completed_at_formatted'));
    }

    public function test_two_tenants_see_the_same_instant_in_their_own_timezones(): void
    {
        [$firstId, $first] = $this->tenantWithMember();
        [$secondId, $second] = $this->tenantWithMember();
        $this->setTimezone($firstId, 'Europe/Budapest');
        $this->setTimezone($secondId, 'Asia/Tokyo');
        $firstSale = $this->createSale($firstId, $this->createLocation($firstId));
        $secondSale = $this->createSale($secondId, $this->createLocation($secondId));

        $this->actAsTenant($firstId);
        $firstResponse = $this->actingAs($first)->getJson(route('pos.sales.show', ['sale' => $firstSale]))->assertOk();

        $this->actAsTenant($secondId);
        $secondResponse = $this->actingAs($second)->getJson(route('pos.sales.show', ['sale' => $secondSale]))->assertOk();

        $this->assertSame($this->formatted('Europe/Budapest'), $firstResponse->json('sale.completed_at_formatted'));
        $this->assertSame($this->formatted('Asia/Tokyo'), $secondResponse->json('sale.completed_at_formatted'));
        $this->assertNotSame(
            $firstResponse->json('sale.completed_at_formatted'),
            $secondResponse->json('sale.completed_at_formatted'),
        );
    }

    public function test_the_public_receipt_uses_the_timezone_of_the_selling_tenant_without_a_session(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->setTimezone($tenantId, 'Asia/Tokyo');
        $saleId = $this->createSale($tenantId, $this->createLocation($tenantId));
        $token = (string) DB::table('pos_sales')->where('id', $saleId)->value('receipt_token');

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->getJson(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('receipt.completed_at_formatted', $this->formatted('Asia/Tokyo'));
    }

    public function test_closing_time_is_shown_in_the_tenant_timezone(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->setTimezone($tenantId, 'America/New_York');
        $this->actAsTenant($tenantId);
        $closedAt = CarbonImmutable::parse(self::INSTANT, 'UTC')->addDay();
        CarbonImmutable::setTestNow($closedAt);

        $response = $this->actingAs($user)
            ->postJson(route('pos.closings.store'), ['date' => '2026-07-01'])
            ->assertCreated();

        $this->assertSame($this->formatted('America/New_York', $closedAt), $response->json('closing.closed_at_formatted'));
    }

    private function formatted(string $timezone, ?CarbonImmutable $at = null): string
    {
        return $this->app->make(IntlFormatter::class)->formatDateTime(
            $at ?? CarbonImmutable::parse(self::INSTANT, 'UTC'),
            app()->getLocale(),
            $timezone,
        );
    }

    private function setTimezone(int $tenantId, string $timezone): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'kft',
            'legal_name' => 'Zone Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'owner@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => $timezone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSale(int $tenantId, int $locationId): int
    {
        return Sale::forTenant((string) $tenantId, function () use ($locationId): int {
            $sale = Sale::query()->create([
                'location_id' => $locationId,
                'customer_id' => null,
                'currency_code' => 'HUF',
                'payment_method' => 'card',
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
                'paid_total' => 1270,
                'change_total' => 0,
                'note' => null,
                'receipt_token' => bin2hex(random_bytes(32)),
                'actor_id' => null,
                'completed_at' => CarbonImmutable::parse(self::INSTANT, 'UTC'),
            ]);

            $sale->lines()->create([
                'product_id' => null,
                'description' => 'Probe item',
                'quantity' => '1.000',
                'unit_price_net' => 1000,
                'vat_rate_basis_points' => 2700,
                'net_total' => 1000,
                'vat_total' => 270,
                'gross_total' => 1270,
            ]);

            return $sale->id;
        });
    }
}
