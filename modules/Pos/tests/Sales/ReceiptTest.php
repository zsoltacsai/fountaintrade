<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ReceiptTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_every_sale_generates_a_unique_64_char_hex_receipt_token_that_is_never_in_list_or_detail_responses(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, ['name' => 'Main Shop']);
        $this->actAsTenant($tenantId);

        $firstResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();

        $secondResponse = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();

        $token1 = (string) $firstResponse->json('receipt.token');
        $token2 = (string) $secondResponse->json('receipt.token');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token1);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token2);
        $this->assertNotSame($token1, $token2);

        $saleId = (int) $firstResponse->json('sale.id');

        $indexJson = $this->actingAs($manager)->getJson(route('pos.index'))->assertOk();
        $this->assertStringNotContainsString($token1, (string) $indexJson->getContent());
        $this->assertStringNotContainsString($token2, (string) $indexJson->getContent());
        $this->assertArrayNotHasKey('receipt_token', (array) $indexJson->json('sales.0'));

        $this->actingAs($manager)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Index')
                ->where('sales.0.id', fn (int $id): bool => $id > 0)
                ->missing('sales.0.receipt_token'));

        $showJson = $this->actingAs($manager)->getJson(route('pos.sales.show', ['sale' => $saleId]))->assertOk();
        $this->assertStringNotContainsString($token1, (string) $showJson->getContent());
        $this->assertArrayNotHasKey('receipt_token', (array) $showJson->json('sale'));

        $this->actingAs($manager)
            ->get(route('pos.sales.show', ['sale' => $saleId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Show')
                ->missing('sale.receipt_token'));
    }

    public function test_authenticated_user_can_print_receipt_and_public_token_endpoint_works_without_auth(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId, ['name' => 'Downtown Desk', 'city' => 'Budapest']);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();

        $saleId = (int) $response->json('sale.id');
        $token = (string) $response->json('receipt.token');

        $this->actingAs($manager)
            ->get(route('pos.sales.receipt', ['sale' => $saleId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Receipt')
                ->where('isPublic', false)
                ->where('receipt.sale_id', $saleId)
                ->where('receipt.receipt_token', $token)
                ->where('receipt.location.name', 'Downtown Desk'));

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Receipt')
                ->where('isPublic', true)
                ->where('receipt.sale_id', $saleId)
                ->where('receipt.gross_total', 1270)
                ->where('receipt.qr_data_uri', fn (string $uri): bool => str_starts_with($uri, 'data:image/svg+xml;base64,')));

        $this->getJson(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('receipt.sale_id', $saleId)
            ->assertJsonPath('receipt.location.name', 'Downtown Desk')
            ->assertJsonMissingPath('receipt.merchant.email')
            ->assertJsonMissingPath('receipt.merchant.phone')
            ->assertJsonCount(1, 'receipt.vat_breakdown');
    }

    public function test_public_receipt_omits_merchant_contact_email_and_phone_even_when_profile_has_them(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenantId,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
            'short_name' => 'Test Shop',
            'tax_number' => '12345678-2-41',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner Name',
            'contact_email' => 'private-owner@example.test',
            'contact_phone' => '+36309998877',
            'invoice_notification_email' => 'invoices@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)
            ->postJson(route('pos.store'), $this->salePayload($locationId))
            ->assertCreated();

        $token = (string) $response->json('receipt.token');

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $publicResponse = $this->getJson(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('receipt.merchant.company_name', 'Test Shop')
            ->assertJsonPath('receipt.merchant.tax_number', '12345678-2-41')
            ->assertJsonMissingPath('receipt.merchant.email')
            ->assertJsonMissingPath('receipt.merchant.phone');

        $this->assertStringNotContainsString('private-owner@example.test', (string) $publicResponse->getContent());
        $this->assertStringNotContainsString('+36309998877', (string) $publicResponse->getContent());
    }

    public function test_invalid_or_unknown_receipt_token_returns_404(): void
    {
        $this->get(route('pos.receipt.public', ['token' => 'not-a-valid-token']))->assertNotFound();
        $this->get(route('pos.receipt.public', ['token' => str_repeat('a', 64)]))->assertNotFound();
    }

    public function test_tenant_cannot_view_or_print_another_tenants_sale_or_receipt(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);
        $this->actAsTenant($tenantB);

        $this->actingAs($managerB)
            ->postJson(route('pos.store'), $this->salePayload($locationB))
            ->assertCreated();

        $foreignSaleId = (int) Sale::withoutTenantScope()->value('id');

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)->getJson(route('pos.sales.show', ['sale' => $foreignSaleId]))->assertNotFound();
        $this->actingAs($managerA)->getJson(route('pos.sales.receipt', ['sale' => $foreignSaleId]))->assertNotFound();
    }

    public function test_public_receipt_endpoint_is_rate_limited(): void
    {
        $url = route('pos.receipt.public', ['token' => str_repeat('b', 64)]);

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson($url)->assertNotFound();
        }

        $this->getJson($url)->assertTooManyRequests()->assertJsonStructure(['message']);
    }
}
