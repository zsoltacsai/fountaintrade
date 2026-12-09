<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Counting;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileCountTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->enableFeature('pos.offline');
        [, $this->token] = $this->pairedDevice($this->tenantId, $this->locationId);
    }

    public function test_the_endpoints_are_not_found_while_the_flag_is_off(): void
    {
        $this->getJson(route('pos.api.stock-take.show'), $this->bearer())->assertNotFound();
        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => 1, 'counts' => [['product_id' => 1, 'quantity' => '1']]], $this->bearer())->assertNotFound();
    }

    public function test_a_malformed_count_is_not_found_rather_than_invalid_while_the_flag_is_off(): void
    {
        $this->putJson(route('pos.api.stock-take.counts'), ['counts' => 'nonsense'], $this->bearer())->assertNotFound();

        $this->enableFeature('pos.mobile-count');
        $this->putJson(route('pos.api.stock-take.counts'), ['counts' => 'nonsense'], $this->bearer())->assertStatus(422);
    }

    public function test_the_device_sees_the_open_stock_take_of_its_location_only(): void
    {
        $this->enableFeature('pos.mobile-count');

        $this->getJson(route('pos.api.stock-take.show'), $this->bearer())->assertOk()->assertJsonPath('stock_take', null);

        $otherLocation = $this->createLocation($this->tenantId, ['code' => 'OTHER', 'name' => 'Other']);
        $this->openStockTake($otherLocation);
        $this->getJson(route('pos.api.stock-take.show'), $this->bearer())->assertJsonPath('stock_take', null);

        $stockTakeId = $this->openStockTake($this->locationId, 'Quarterly');
        $this->getJson(route('pos.api.stock-take.show'), $this->bearer())
            ->assertOk()
            ->assertJsonPath('stock_take.id', $stockTakeId)
            ->assertJsonPath('stock_take.note', 'Quarterly')
            ->assertJsonPath('stock_take.counted', []);
    }

    public function test_counts_are_recorded_in_the_stock_take_and_a_resend_replaces_them(): void
    {
        $this->enableFeature('pos.mobile-count');
        $coffee = $this->createProduct($this->tenantId, ['sku' => 'COF']);
        $tea = $this->createProduct($this->tenantId, ['sku' => 'TEA']);
        $stockTakeId = $this->openStockTake($this->locationId);

        $this->putJson(route('pos.api.stock-take.counts'), [
            'stock_take_id' => $stockTakeId,
            'counts' => [['product_id' => $coffee, 'quantity' => '4'], ['product_id' => $tea, 'quantity' => '2,5']],
        ], $this->bearer())
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('results.0.status', 'counted')
            ->assertJsonPath('results.1.status', 'counted');

        $this->putJson(route('pos.api.stock-take.counts'), [
            'stock_take_id' => $stockTakeId,
            'counts' => [['product_id' => $coffee, 'quantity' => '6']],
        ], $this->bearer())->assertOk();

        $counted = [];
        foreach ($this->getJson(route('pos.api.stock-take.show'), $this->bearer())->json('stock_take.counted') as $line) {
            $counted[(int) $line['product_id']] = (float) $line['quantity'];
        }

        $this->assertSame(6.0, $counted[$coffee]);
        $this->assertSame(2.5, $counted[$tea]);
    }

    public function test_an_unknown_product_is_reported_per_item_without_failing_the_rest(): void
    {
        $this->enableFeature('pos.mobile-count');
        $coffee = $this->createProduct($this->tenantId, ['sku' => 'COF']);
        $stockTakeId = $this->openStockTake($this->locationId);

        $this->putJson(route('pos.api.stock-take.counts'), [
            'stock_take_id' => $stockTakeId,
            'counts' => [['product_id' => 999999, 'quantity' => '1'], ['product_id' => $coffee, 'quantity' => '3']],
        ], $this->bearer())
            ->assertOk()
            ->assertJsonPath('results.0.status', 'unknown_product')
            ->assertJsonPath('results.1.status', 'counted');
    }

    public function test_a_closed_or_foreign_stock_take_is_rejected(): void
    {
        $this->enableFeature('pos.mobile-count');
        $coffee = $this->createProduct($this->tenantId, ['sku' => 'COF']);
        $payload = fn (int $id): array => ['stock_take_id' => $id, 'counts' => [['product_id' => $coffee, 'quantity' => '1']]];

        $otherLocation = $this->createLocation($this->tenantId, ['code' => 'OTHER', 'name' => 'Other']);
        $foreign = $this->openStockTake($otherLocation);
        $this->putJson(route('pos.api.stock-take.counts'), $payload($foreign), $this->bearer())
            ->assertStatus(409)
            ->assertJsonPath('status', 'unknown_stock_take');

        $stockTakeId = $this->openStockTake($this->locationId);
        $this->app->make(StockTakes::class)->cancel($stockTakeId);
        $this->putJson(route('pos.api.stock-take.counts'), $payload($stockTakeId), $this->bearer())
            ->assertStatus(409)
            ->assertJsonPath('status', 'not_open');
    }

    public function test_the_payload_is_validated(): void
    {
        $this->enableFeature('pos.mobile-count');

        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => 1, 'counts' => []], $this->bearer())->assertStatus(422);
        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => 1, 'counts' => [['product_id' => 1, 'quantity' => '-1']]], $this->bearer())->assertStatus(422);
        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => 1, 'counts' => [['product_id' => 1, 'quantity' => '1.2345']]], $this->bearer())->assertStatus(422);
        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => 1, 'counts' => [['product_id' => 1, 'quantity' => '1']]], [])->assertUnauthorized();
    }

    public function test_a_device_of_another_tenant_cannot_see_or_count_into_this_stock_take(): void
    {
        $this->enableFeature('pos.mobile-count');
        $stockTakeId = $this->openStockTake($this->locationId);

        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $otherLocation = $this->createLocation($otherTenant);
        [, $otherToken] = $this->pairedDevice($otherTenant, $otherLocation, 'Other');
        $headers = ['Authorization' => 'Bearer '.$otherToken];

        $this->getJson(route('pos.api.stock-take.show'), $headers)->assertOk()->assertJsonPath('stock_take', null);
        $this->putJson(route('pos.api.stock-take.counts'), ['stock_take_id' => $stockTakeId, 'counts' => [['product_id' => 1, 'quantity' => '1']]], $headers)
            ->assertStatus(409)
            ->assertJsonPath('status', 'unknown_stock_take');
    }

    public function test_the_catalog_tells_the_terminal_whether_the_count_is_enabled(): void
    {
        $this->getJson(route('pos.api.catalog'), $this->bearer())->assertJsonPath('settings.mobile_count', false);

        $this->enableFeature('pos.mobile-count');
        $this->getJson(route('pos.api.catalog'), $this->bearer())->assertJsonPath('settings.mobile_count', true);
    }

    public function test_only_the_terminal_may_use_the_camera(): void
    {
        $this->get('/pos-terminal')->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()');
        $this->get('/pos-terminal/display')->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()');
        $this->get('/')->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()');
    }

    private function openStockTake(int $locationId, ?string $note = null): int
    {
        $this->actAsTenant($this->tenantId);

        return $this->app->make(StockTakes::class)->open($locationId, $note)->id;
    }

    /**
     * @return array{Authorization: string}
     */
    private function bearer(): array
    {
        return ['Authorization' => 'Bearer '.$this->token];
    }
}
