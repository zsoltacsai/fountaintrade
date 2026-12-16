<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\Pos\Models\DailyClosing;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use FountainTrade\Pos\Tests\Concerns\SubmittedDaysFake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OfflineSaleSyncTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private User $manager;

    private Device $device;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->enableFeature('pos.offline');
        [$this->device, $this->token] = $this->pairedDevice($this->tenantId, $this->locationId);
    }

    public function test_the_first_send_creates_the_sale_and_a_repeat_returns_the_stored_one(): void
    {
        $productId = $this->createProduct($this->tenantId, ['sku' => 'OFF-1']);
        $this->setStock($this->tenantId, $this->locationId, $productId, '5');
        $payload = $this->offlineSale(1, ['lines' => [[
            'product_sku' => 'OFF-1',
            'quantity' => '2',
            'unit_price' => '1000',
            'vat_rate_code' => 'standard',
        ]]]);

        $first = $this->apiPost('pos.api.sales.store', $this->token, $payload)
            ->assertCreated()
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('sale.receipt_number', 'FT-D01-000001')
            ->assertJsonPath('sale.client_uuid', $payload['client_uuid'])
            ->assertJsonPath('sale.flags', []);

        $second = $this->apiPost('pos.api.sales.store', $this->token, $payload)
            ->assertOk()
            ->assertJsonPath('status', 'replayed');

        $this->assertSame($first->json('sale.id'), $second->json('sale.id'));
        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('inventory_stock_movements')->count());
        $this->assertSame('3.000', DB::table('inventory_stock_levels')->value('quantity'));

        $sale = DB::table('pos_sales')->first();
        $this->assertNotNull($sale);
        $this->assertSame($payload['receipt_token'], $sale->receipt_token);
        $this->assertSame($this->device->id, (int) $sale->device_id);
        $this->assertSame($this->device->paired_by, $sale->actor_id === null ? null : (int) $sale->actor_id);
        $this->assertSame('2026-12-08 11:55:00', $sale->completed_at);
    }

    public function test_a_malformed_request_is_a_validation_error_and_is_not_queued(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['client_uuid' => 'nope']))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['receipt_token' => 'short']))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['receipt_number' => 'FT-D02-000001']))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => []]))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['payment_method' => 'cash']))->assertStatus(422);

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_offline_conflicts')->count());
    }

    public function test_a_gap_in_the_device_receipt_numbers_is_flagged_but_the_sale_is_kept(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1))->assertCreated()->assertJsonPath('sale.flags', []);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(3))
            ->assertCreated()
            ->assertJsonPath('sale.flags', ['sequence_gap']);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(4))->assertCreated()->assertJsonPath('sale.flags', []);
        $this->assertSame(3, DB::table('pos_sales')->count());
    }

    public function test_a_sale_without_enough_stock_is_kept_and_takes_the_level_negative(): void
    {
        $productId = $this->createProduct($this->tenantId, ['sku' => 'LOW-1']);
        $this->setStock($this->tenantId, $this->locationId, $productId, '1');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => 'LOW-1',
            'quantity' => '3',
            'unit_price' => '500',
            'vat_rate_code' => 'standard',
        ]]]))
            ->assertCreated()
            ->assertJsonPath('sale.flags', ['negative_stock']);

        $this->assertSame('-2.000', DB::table('inventory_stock_levels')->value('quantity'));
    }

    public function test_an_unknown_or_inactive_product_keeps_the_sale_as_an_unlinked_line(): void
    {
        $this->createProduct($this->tenantId, ['sku' => 'OLD-1', 'active' => false]);

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [
            ['product_sku' => 'GONE-1', 'description' => 'Vanished item', 'quantity' => '1', 'unit_price' => '700', 'vat_rate_code' => 'standard'],
            ['product_sku' => 'OLD-1', 'description' => 'Retired item', 'quantity' => '1', 'unit_price' => '300', 'vat_rate_code' => 'standard'],
        ]]))
            ->assertCreated()
            ->assertJsonPath('sale.flags', ['product_unknown']);

        $lines = DB::table('pos_sale_lines')->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertNull($lines[0]->product_id);
        $this->assertSame('GONE-1', $lines[0]->unknown_sku);
        $this->assertSame('Vanished item', $lines[0]->description);
        $this->assertSame('OLD-1', $lines[1]->unknown_sku);
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    public function test_the_price_the_customer_paid_wins_over_the_catalogue_price(): void
    {
        $productId = $this->createProduct($this->tenantId, ['sku' => 'PRICE-1', 'sale_price_net' => 5000]);
        $this->setStock($this->tenantId, $this->locationId, $productId, '5');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => 'PRICE-1',
            'quantity' => '1',
            'unit_price' => '800',
            'vat_rate_code' => 'standard',
        ]]]))->assertCreated();

        $this->assertSame(800, (int) DB::table('pos_sales')->value('net_total'));
    }

    public function test_an_unknown_vat_code_goes_to_the_conflict_queue(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => null,
            'description' => 'Odd',
            'quantity' => '1',
            'unit_price' => '1000',
            'vat_rate_code' => 'imaginary',
        ]]]))
            ->assertAccepted()
            ->assertJsonPath('status', 'conflict')
            ->assertJsonPath('conflict.reason', 'unknown_vat_rate');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('pos_offline_conflicts')->count());
    }

    public function test_a_conflict_does_not_stop_the_queue_and_a_resend_returns_the_same_conflict(): void
    {
        $bad = $this->offlineSale(1, ['lines' => [[
            'product_sku' => null, 'description' => 'Odd', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'imaginary',
        ]]]);

        $first = $this->apiPost('pos.api.sales.store', $this->token, $bad)->assertAccepted();
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2))->assertCreated()->assertJsonPath('sale.flags', []);
        $again = $this->apiPost('pos.api.sales.store', $this->token, $bad)->assertAccepted();

        $this->assertSame($first->json('conflict.id'), $again->json('conflict.id'));
        $this->assertSame(1, DB::table('pos_offline_conflicts')->count());
        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    public function test_the_twelve_hour_window_runs_from_the_last_contact_before_the_offline_period(): void
    {
        $this->travelTo('2026-12-08 12:00:00');
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$this->token])->assertOk();

        $this->travelTo('2026-12-09 01:00:00');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '2026-12-08 23:59:00']))
            ->assertCreated();
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['device_completed_at' => '2026-12-09 00:01:00']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'offline_window_exceeded');
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(3, ['device_completed_at' => '2026-12-09 00:59:00']))
            ->assertCreated();
    }

    public function test_a_sale_dated_long_before_the_last_contact_is_a_clock_conflict_and_acceptance_uses_the_server_time(): void
    {
        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '1970-01-01T00:00:00Z']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'clock_in_past')
            ->json('conflict.id');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['device_completed_at' => '2026-12-08 00:30:00']))
            ->assertCreated();

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))->assertOk();

        $accepted = DB::table('pos_sales')->where('receipt_number', 'FT-D01-000001')->first();
        $this->assertNotNull($accepted);
        $this->assertSame('2026-12-08 12:00:00', $accepted->completed_at);
        $this->assertSame('1970-01-01 00:00:01', $accepted->device_completed_at);
    }

    public function test_a_resolved_conflict_no_longer_keeps_the_receipt_token(): void
    {
        $rejectedId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => now()->addHour()->toIso8601String()]))->json('conflict.id');
        $acceptedId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['device_completed_at' => '1970-01-01T00:00:00Z']))->json('conflict.id');

        $this->assertStringContainsString('receipt_token', (string) DB::table('pos_offline_conflicts')->where('id', $rejectedId)->value('payload'));

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)->postJson(route('pos.conflicts.reject', ['conflict' => $rejectedId]))->assertOk();
        $this->actingAs($this->manager)->postJson(route('pos.conflicts.accept', ['conflict' => $acceptedId]))->assertOk();

        $this->assertSame(0, DB::table('pos_offline_conflicts')->where('payload', 'like', '%receipt_token%')->count());
    }

    public function test_the_vat_date_follows_the_tenant_timezone_for_the_check_and_the_resolution(): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $this->tenantId,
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
            'timezone' => 'America/New_York',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('core_vat_rates')->insert([
            'country_code' => 'HU',
            'code' => 'edge',
            'name_hu' => 'Edge',
            'name_en' => 'Edge',
            'rate_basis_points' => 1800,
            'valid_from' => '2026-12-08',
            'valid_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $line = static fn (): array => [[
            'product_sku' => null, 'description' => 'Edge item', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'edge',
        ]];

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '2026-12-08T03:00:00Z', 'lines' => $line()]))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'unknown_vat_rate');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['device_completed_at' => '2026-12-08T06:00:00Z', 'lines' => $line()]))
            ->assertCreated();

        $this->assertSame(1800, (int) DB::table('pos_sale_lines')->value('vat_rate_basis_points'));
    }

    public function test_a_device_number_above_ninety_nine_gets_a_wider_receipt_prefix(): void
    {
        DB::table('pos_devices')->where('id', $this->device->id)->update(['device_number' => 100]);

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['receipt_number' => 'FT-D100-000001']))
            ->assertCreated()
            ->assertJsonPath('sale.receipt_number', 'FT-D100-000001');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['receipt_number' => 'FT-D10-000002']))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['receipt_number' => 'FT-D01-000002']))->assertStatus(422);
    }

    public function test_a_sale_dated_in_the_future_is_a_clock_conflict(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => now()->addHour()->toIso8601String()]))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'clock_in_future');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['device_completed_at' => now()->addMinutes(4)->toIso8601String()]))
            ->assertCreated();
    }

    public function test_a_sale_from_a_closed_day_is_a_conflict_and_accepting_it_uses_the_server_time(): void
    {
        $this->travelTo('2026-12-09 01:00:00');
        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)->postJson(route('pos.closings.store'), ['date' => '2026-12-08'])->assertCreated();

        $payload = $this->offlineSale(1, ['device_completed_at' => '2026-12-08 22:30:00']);
        $response = $this->apiPost('pos.api.sales.store', $this->token, $payload)
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'closed_day');

        $conflictId = (int) $response->json('conflict.id');
        $this->assertSame(0, DB::table('pos_sales')->count());

        $this->actAsTenant($this->tenantId);
        $this->enableFeature('pos.offline');
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertOk()
            ->assertJsonPath('conflict.status', 'accepted');

        $sale = DB::table('pos_sales')->first();
        $this->assertNotNull($sale);
        $this->assertSame('2026-12-09 01:00:00', $sale->completed_at);
        $this->assertSame('2026-12-08 22:30:00', $sale->device_completed_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.offline.conflict_accepted')->count());
        $this->assertSame((int) $sale->id, (int) DB::table('pos_offline_conflicts')->value('sale_id'));
    }

    public function test_a_sale_from_a_submitted_day_is_a_closed_day_conflict_that_lands_after_the_submitted_days(): void
    {
        $this->travelTo('2026-12-09 01:00:00');
        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake(['2026-12-08', '2026-12-09']));

        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '2026-12-08 22:30:00']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'closed_day')
            ->json('conflict.id');

        $this->assertSame(0, DB::table('pos_sales')->count());

        $this->actAsTenant($this->tenantId);
        $this->enableFeature('pos.offline');
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertOk()
            ->assertJsonPath('conflict.status', 'accepted');

        $this->assertSame('2026-12-09 23:00:00', DB::table('pos_sales')->value('completed_at'));
    }

    public function test_a_conflict_stays_pending_when_no_open_day_can_be_found(): void
    {
        $this->travelTo('2026-12-09 01:00:00');
        $this->app->instance(SubmittedDayLookup::class, new SubmittedDaysFake([], everyDay: true));

        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '2026-12-08 22:30:00']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'closed_day')
            ->json('conflict.id');

        $this->actAsTenant($this->tenantId);
        $this->enableFeature('pos.offline');
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'still_in_conflict');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame('pending', DB::table('pos_offline_conflicts')->where('id', $conflictId)->value('status'));
    }

    public function test_accepting_a_closed_day_conflict_lands_on_the_next_open_instant(): void
    {
        $this->travelTo('2026-12-09 01:00:00');
        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)->postJson(route('pos.closings.store'), ['date' => '2026-12-08'])->assertCreated();

        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => '2026-12-08 22:30:00']))
            ->assertAccepted()
            ->json('conflict.id');

        DailyClosing::forTenant($this->tenantId, fn () => DailyClosing::query()->create([
            'closing_date' => '2026-12-09',
            'location_id' => null,
            'scope_key' => 'all',
            'currency_code' => 'HUF',
            'sales_count' => 0,
            'returns_count' => 0,
            'sales_net_total' => 0,
            'sales_vat_total' => 0,
            'sales_gross_total' => 0,
            'returns_net_total' => 0,
            'returns_vat_total' => 0,
            'returns_gross_total' => 0,
            'net_total' => 0,
            'vat_total' => 0,
            'gross_total' => 0,
            'vat_breakdown' => [],
            'payment_breakdown' => [],
            'cash_summary' => [],
            'note' => null,
            'actor_id' => null,
            'closed_at' => CarbonImmutable::parse('2026-12-09 00:30:00', 'UTC'),
        ]));

        $this->actAsTenant($this->tenantId);
        $this->enableFeature('pos.offline');
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertOk()
            ->assertJsonPath('conflict.status', 'accepted');

        $this->assertSame('2026-12-10 00:00:00', DB::table('pos_sales')->value('completed_at'));
    }

    public function test_a_manager_accepts_a_window_conflict_and_keeps_the_device_time(): void
    {
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$this->token])->assertOk();
        $this->travelTo('2026-12-09 12:00:00');

        $payload = $this->offlineSale(1, ['device_completed_at' => '2026-12-09 02:00:00']);
        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $payload)
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'offline_window_exceeded')
            ->json('conflict.id');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertOk();

        $this->assertSame('2026-12-09 02:00:00', DB::table('pos_sales')->value('completed_at'));
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertStatus(409);
    }

    public function test_a_manager_rejects_a_conflict_and_it_is_audited(): void
    {
        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => now()->addHour()->toIso8601String()]))
            ->assertAccepted()
            ->json('conflict.id');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.reject', ['conflict' => $conflictId]), ['note' => 'Clock was wrong'])
            ->assertOk()
            ->assertJsonPath('conflict.status', 'rejected')
            ->assertJsonPath('conflict.resolution_note', 'Clock was wrong');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.offline.conflict_rejected')->count());
        $this->actingAs($this->manager)->getJson(route('pos.conflicts.index'))->assertOk()->assertJsonCount(0, 'conflicts');
    }

    public function test_a_conflict_that_cannot_succeed_is_not_acceptable(): void
    {
        $conflictId = (int) $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => null, 'description' => 'Odd', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_code' => 'imaginary',
        ]]]))->json('conflict.id');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->manager)
            ->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_acceptable');

        $listed = $this->actingAs($this->manager)->getJson(route('pos.conflicts.index'))->assertOk()->json('conflicts');
        $this->assertCount(1, $listed);
        $this->assertFalse($listed[0]['acceptable']);
        $this->assertArrayNotHasKey('receipt_token', $listed[0]['payload']);
    }

    public function test_a_reused_receipt_number_or_token_is_a_conflict(): void
    {
        $first = $this->offlineSale(1);
        $this->apiPost('pos.api.sales.store', $this->token, $first)->assertCreated();

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'receipt_number_conflict');

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['receipt_token' => $first['receipt_token']]))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'token_collision');

        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    public function test_an_inactive_location_sends_the_sale_to_the_conflict_queue_without_touching_stock(): void
    {
        $productId = $this->createProduct($this->tenantId, ['sku' => 'LOC-1']);
        $this->setStock($this->tenantId, $this->locationId, $productId, '5');
        DB::table('inventory_locations')->where('id', $this->locationId)->update(['active' => false]);

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['lines' => [[
            'product_sku' => 'LOC-1', 'quantity' => '1', 'unit_price' => '500', 'vat_rate_code' => 'standard',
        ]]]))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'invalid_location');

        $this->assertSame('5.000', DB::table('inventory_stock_levels')->value('quantity'));
    }

    public function test_a_cash_sale_without_an_open_register_is_kept_and_flagged(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['payment_method' => 'cash', 'cash_received' => '2000']))
            ->assertCreated()
            ->assertJsonPath('sale.flags', ['cash_not_recorded']);

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(2, ['payment_method' => 'cash', 'cash_received' => '500']))
            ->assertAccepted()
            ->assertJsonPath('conflict.reason', 'invalid_sale')
            ->assertJsonPath('status', 'conflict');

        $this->assertSame(1, DB::table('pos_sales')->count());
    }

    public function test_a_cash_sale_with_an_open_register_is_recorded_in_the_cash_book(): void
    {
        $this->actAsTenant($this->tenantId);
        $cash = $this->app->make(CashBook::class);
        $this->actingAs($this->manager);
        $register = $cash->createRegister($this->locationId, 'Main', 'HUF', null);
        $cash->open($register->id, '10000', null);

        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['payment_method' => 'cash', 'cash_received' => '2000']))
            ->assertCreated()
            ->assertJsonPath('sale.flags', []);

        $this->assertSame(1, DB::table('cash_movements')->where('reference', '#'.DB::table('pos_sales')->value('id'))->count());
    }

    public function test_an_offline_cash_sale_is_rounded_like_an_online_one(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, [
            'payment_method' => 'cash',
            'cash_received' => '2000',
            'lines' => [[
                'product_sku' => null, 'description' => 'Rounded', 'quantity' => '1', 'unit_price' => '1000.40', 'price_basis' => 'gross', 'vat_rate_code' => 'standard',
            ]],
        ]))->assertCreated();

        $sale = DB::table('pos_sales')->first();
        $this->assertNotNull($sale);
        $this->assertSame(1000, (int) $sale->gross_total);
        $this->assertSame(0, (int) $sale->rounding_total);
    }

    public function test_the_offline_conflict_queue_is_isolated_between_tenants(): void
    {
        $this->apiPost('pos.api.sales.store', $this->token, $this->offlineSale(1, ['device_completed_at' => now()->addHour()->toIso8601String()]))->assertAccepted();

        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherManager)->getJson(route('pos.conflicts.index'))->assertOk()->assertJsonCount(0, 'conflicts');
        $conflictId = (int) OfflineConflict::withoutTenantScope()->value('id');
        $this->actingAs($otherManager)->postJson(route('pos.conflicts.reject', ['conflict' => $conflictId]))->assertNotFound();
    }
}
