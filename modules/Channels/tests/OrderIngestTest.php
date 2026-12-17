<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\OrderDeductions;
use FountainTrade\Channels\Services\OrderIngest;
use FountainTrade\Channels\Services\OrderOutcome;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrderIngestTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private int $productId;

    private OrderIngest $ingest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        $this->productId = $this->catalogProduct($this->tenantId, 'SKU-10');
        ProductLink::query()->create([
            'connection_id' => $this->connectionId,
            'product_id' => $this->productId,
            'external_id' => '10',
            'external_sku' => 'SKU-10',
            'status' => LinkStatus::Linked,
            'matched_by' => 'sku',
        ]);
        $this->ingest = $this->app->make(OrderIngest::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_a_paid_order_is_stored_with_linked_lines_and_an_encrypted_buyer(): void
    {
        $outcome = $this->apply($this->order('501', buyer: ['billing_email' => 'canary-buyer@example.invalid']));

        $this->assertSame(OrderOutcome::Created, $outcome);
        $order = Order::query()->firstOrFail();
        $this->assertSame(Order::RECEIVED, $order->status);
        $this->assertSame(1, $order->version);
        $this->assertSame($this->productId, OrderLine::query()->value('product_id'));
        $this->assertSame('canary-buyer@example.invalid', $order->buyer['billing_email']);
        $this->assertSame(64, strlen((string) $order->buyer_email_hash));
        $this->assertStringNotContainsString('canary-buyer', (string) $order->buyer_email_hash);
        $raw = (string) DB::table('channels_orders')->value('buyer');
        $this->assertStringNotContainsString('canary-buyer', $raw);
        $this->assertStringNotContainsString('canary-buyer', (string) json_encode(DB::table('channels_orders')->first()));
    }

    public function test_the_same_order_twice_is_one_row_and_an_unchanged_reread_adds_no_version(): void
    {
        $this->apply($this->order('501'));
        $second = $this->apply($this->order('501'), CarbonImmutable::now()->addMinute());

        $this->assertSame(OrderOutcome::Unchanged, $second);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, Order::query()->value('version'));
        $this->assertSame(1, OrderLine::query()->count());
    }

    public function test_an_older_modification_never_overwrites_a_newer_one(): void
    {
        $this->apply($this->order('501', modified: '2026-12-10 10:00:00', quantity: '3'));

        $outcome = $this->apply($this->order('501', modified: '2026-12-10 09:00:00', quantity: '1'));

        $this->assertSame(OrderOutcome::Discarded, $outcome);
        $this->assertSame('3.0000', (string) OrderLine::query()->value('quantity'));
    }

    public function test_a_newer_modification_creates_a_new_version_and_replaces_the_lines(): void
    {
        $this->apply($this->order('501', modified: '2026-12-10 10:00:00', quantity: '3'));

        $outcome = $this->apply($this->order('501', modified: '2026-12-10 10:05:00', quantity: '1'));

        $this->assertSame(OrderOutcome::Updated, $outcome);
        $this->assertSame(2, Order::query()->value('version'));
        $this->assertSame(1, OrderLine::query()->count());
        $this->assertSame('1.0000', (string) OrderLine::query()->value('quantity'));
    }

    public function test_the_same_timestamp_with_different_content_read_later_is_a_new_version(): void
    {
        $this->apply($this->order('501', quantity: '3'), CarbonImmutable::now()->subMinutes(5));

        $outcome = $this->apply($this->order('501', quantity: '1'), CarbonImmutable::now());

        $this->assertSame(OrderOutcome::Updated, $outcome);
        $this->assertSame(2, Order::query()->value('version'));
        $this->assertSame('1.0000', (string) OrderLine::query()->value('quantity'));
    }

    public function test_the_same_timestamp_with_different_content_read_earlier_asks_for_a_reread(): void
    {
        $this->apply($this->order('501', quantity: '3'), CarbonImmutable::now());

        $outcome = $this->apply($this->order('501', quantity: '1'), CarbonImmutable::now()->subMinutes(5));

        $this->assertSame(OrderOutcome::NeedsReread, $outcome);
        $this->assertSame(1, Order::query()->value('version'));
        $this->assertSame('3.0000', (string) OrderLine::query()->value('quantity'));
    }

    public function test_a_newer_revision_at_the_same_timestamp_is_applied(): void
    {
        $this->apply($this->order('501', quantity: '3', revision: '4'), CarbonImmutable::now());

        $outcome = $this->apply($this->order('501', quantity: '1', revision: '5'), CarbonImmutable::now()->subMinutes(5));

        $this->assertSame(OrderOutcome::Updated, $outcome);
        $this->assertSame('5', Order::query()->value('external_revision'));
    }

    public function test_external_ingest_rereads_until_the_content_settles(): void
    {
        $this->connector->useOrders([$this->order('501', quantity: '2')]);

        $this->assertSame(OrderOutcome::Created, $this->ingest->ingestExternal($this->connectionId, '501', 'webhook'));
        $this->assertSame(OrderOutcome::Unchanged, $this->ingest->ingestExternal($this->connectionId, '501', 'webhook'));
        $this->assertSame(1, Order::query()->count());
    }

    public function test_an_order_with_a_status_that_is_not_imported_is_not_created(): void
    {
        $this->assertSame(OrderOutcome::Skipped, $this->apply($this->order('501', status: 'pending')));
        $this->assertSame(OrderOutcome::Skipped, $this->apply($this->order('502', status: 'cancelled')));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_import_statuses_of_the_connection_are_honoured(): void
    {
        $connection = $this->connection();
        $connection->forceFill(['settings' => ['orders' => ['import_statuses' => ['pending']]]])->save();

        $this->assertSame(OrderOutcome::Created, $this->apply($this->order('501', status: 'pending')));
        $this->assertSame(OrderOutcome::Skipped, $this->apply($this->order('502', status: 'processing')));
    }

    public function test_a_cancelled_remote_order_cancels_an_open_local_one_and_releases_the_stock(): void
    {
        $this->apply($this->order('501', modified: '2026-12-10 10:00:00'));
        $this->assertSame(['2'], array_values($this->deductions()));

        $outcome = $this->apply($this->order('501', status: 'cancelled', modified: '2026-12-10 11:00:00'));

        $this->assertSame(OrderOutcome::Cancelled, $outcome);
        $this->assertSame(Order::CANCELLED, Order::query()->value('status'));
        $this->assertSame([], $this->deductions());
    }

    public function test_an_approved_order_only_records_that_it_changed(): void
    {
        $this->apply($this->order('501', modified: '2026-12-10 10:00:00', quantity: '2'));
        Order::query()->update(['status' => Order::APPROVED]);

        $outcome = $this->apply($this->order('501', modified: '2026-12-10 11:00:00', quantity: '5'));

        $this->assertSame(OrderOutcome::ChangedAfterApproval, $outcome);
        $order = Order::query()->firstOrFail();
        $this->assertTrue($order->changed_after_approval);
        $this->assertSame(Order::APPROVED, $order->status);
        $this->assertSame('2.0000', (string) OrderLine::query()->value('quantity'));
    }

    public function test_a_change_after_the_approval_notifies_once_and_a_cancellation_only_flags_it(): void
    {
        $this->apply($this->order('501', modified: '2026-12-10 10:00:00'));
        Order::query()->update(['status' => Order::APPROVED]);

        $this->assertSame(OrderOutcome::ChangedAfterApproval, $this->apply($this->order('501', modified: '2026-12-10 11:00:00', quantity: '5')));
        $this->assertSame(1, DB::table('core_notifications')->count());

        $this->assertSame(OrderOutcome::ChangedAfterApproval, $this->apply($this->order('501', status: 'cancelled', modified: '2026-12-10 12:00:00')));

        $order = Order::query()->firstOrFail();
        $this->assertSame(Order::APPROVED, $order->status);
        $this->assertTrue($order->changed_after_approval);
        $this->assertSame(1, DB::table('core_notifications')->count());
    }

    public function test_an_unlinked_line_needs_attention(): void
    {
        $this->apply($this->order('501', productId: '999'));

        $order = Order::query()->firstOrFail();
        $this->assertSame(Order::NEEDS_ATTENTION, $order->status);
        $this->assertSame(['unlinked_line'], $order->attention);
        $this->assertSame([], $this->deductions());
    }

    public function test_another_currency_needs_attention(): void
    {
        $this->apply($this->order('501', currency: 'EUR'));

        $this->assertContains('currency_mismatch', Order::query()->firstOrFail()->attention ?? []);
    }

    public function test_an_unknown_vat_rate_needs_attention(): void
    {
        $this->apply($this->order('501', vat: 1234));
        $this->apply($this->order('502', vat: null));

        $this->assertSame(['unknown_vat_rate'], Order::query()->where('external_id', '501')->firstOrFail()->attention);
        $this->assertSame(['unknown_vat_rate'], Order::query()->where('external_id', '502')->firstOrFail()->attention);
    }

    public function test_a_total_that_does_not_add_up_needs_attention(): void
    {
        $this->apply($this->order('501', grossTotal: 9999));

        $this->assertSame(['totals_mismatch'], Order::query()->firstOrFail()->attention);
    }

    public function test_net_and_tax_that_do_not_add_up_with_the_shipping_need_attention(): void
    {
        $this->apply($this->order('501', netTotal: 5000));

        $this->assertSame(['totals_mismatch'], Order::query()->firstOrFail()->attention);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badQuantities(): iterable
    {
        yield 'negative' => ['-2'];
        yield 'zero' => ['0'];
        yield 'text' => ['abc'];
        yield 'too large' => ['1000001'];
        yield 'too many decimals' => ['1.0001'];
        yield 'exponent' => ['1e3'];
        yield 'empty' => [''];
    }

    #[DataProvider('badQuantities')]
    public function test_an_invalid_quantity_never_reaches_the_deduction(string $quantity): void
    {
        $this->apply($this->order('501', quantity: $quantity));

        $order = Order::query()->firstOrFail();
        $this->assertSame(Order::NEEDS_ATTENTION, $order->status);
        $this->assertContains('invalid_quantity', $order->attention ?? []);
        $this->assertSame('0.0000', (string) OrderLine::query()->value('quantity'));
        $this->assertNull(OrderLine::query()->value('product_id'));
        $this->assertSame([], $this->deductions());
    }

    public function test_a_negative_quantity_line_in_a_received_row_is_ignored_by_the_deduction(): void
    {
        $this->apply($this->order('501', quantity: '2'));
        DB::table('channels_order_lines')->update(['quantity' => '-5']);

        $this->assertSame([], $this->deductions());
    }

    public function test_an_order_that_was_fixed_leaves_attention_with_a_new_version(): void
    {
        $this->apply($this->order('501', productId: '999', modified: '2026-12-10 10:00:00'));

        $this->apply($this->order('501', modified: '2026-12-10 10:30:00'));

        $order = Order::query()->firstOrFail();
        $this->assertSame(Order::RECEIVED, $order->status);
        $this->assertNull($order->attention);
        $this->assertSame(2, $order->version);
    }

    public function test_an_open_order_lowers_the_quantity_that_is_sent_to_the_shop(): void
    {
        $this->apply($this->order('501', quantity: '2'));
        $this->apply($this->order('502', quantity: '1.5'));

        $this->assertSame([$this->productId => '3.5'], $this->deductions());
    }

    public function test_the_intake_is_capped_per_connection_and_hour(): void
    {
        config()->set('channels.orders_per_hour', 2);
        Log::spy();

        $this->assertSame(OrderOutcome::Created, $this->apply($this->order('1')));
        $this->assertSame(OrderOutcome::Created, $this->apply($this->order('2')));
        $this->assertSame(OrderOutcome::Throttled, $this->apply($this->order('3')));
        $this->assertSame(2, Order::query()->count());
    }

    public function test_an_oversized_order_is_truncated_not_stored_whole(): void
    {
        $lines = [];

        for ($i = 1; $i <= OrderIngest::MAX_LINES + 20; $i++) {
            $lines[] = $this->line((string) $i, '10', '1');
        }

        $this->apply($this->order('501', lines: $lines));

        $this->assertSame(OrderIngest::MAX_LINES, OrderLine::query()->count());
        $this->assertContains('too_many_lines', Order::query()->firstOrFail()->attention ?? []);
    }

    public function test_another_tenants_connection_cannot_be_ingested_into(): void
    {
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app->make(Entitlements::class)->assignPlanForTenant($otherTenant, PlanSlug::Business);
        $foreign = $this->connection();
        $this->actAsTenant($otherTenant);

        try {
            $this->ingest->ingestExternal($foreign->id, '501', 'webhook');
            $this->fail('A foreign connection was used.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        try {
            $this->ingest->apply($foreign, $this->order('501'), CarbonImmutable::now(), 'poll');
            $this->fail('A foreign connection was used.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        $this->assertSame(0, DB::table('channels_orders')->count());
    }

    public function test_the_service_refuses_when_the_flag_is_off(): void
    {
        $this->disableFeature('channels.orders');

        try {
            $this->ingest->apply($this->connection(), $this->order('501'), CarbonImmutable::now(), 'poll');
            $this->fail('The flag was not checked.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_service_refuses_without_the_module_in_the_plan(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($tenantId);
        $this->actingAs($owner);

        try {
            $this->ingest->ingestExternal($this->connectionId, '501', 'webhook');
            $this->fail('The module entitlement was not checked.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('module_not_entitled', $exception->reason);
        }
    }

    public function test_the_purger_removes_orders_and_lines(): void
    {
        $this->apply($this->order('501'));

        $this->app->make(ChannelsDataPurger::class)->purge($this->tenantId);

        $this->assertSame(0, DB::table('channels_orders')->count());
        $this->assertSame(0, DB::table('channels_order_lines')->count());
    }

    private function connection(): Connection
    {
        return Connection::query()->findOrFail($this->connectionId);
    }

    private function apply(RemoteOrder $order, ?CarbonImmutable $startedAt = null): OrderOutcome
    {
        return $this->ingest->apply($this->connection(), $order, $startedAt ?? CarbonImmutable::now(), 'webhook');
    }

    /**
     * @return array<int, string>
     */
    private function deductions(): array
    {
        return $this->app->make(OrderDeductions::class)->quantitiesFor([$this->productId]);
    }

    private function line(string $id, string $productId, string $quantity, ?int $vat = 2700): RemoteOrderLine
    {
        return new RemoteOrderLine($id, 'product', $productId, 'SKU-'.$productId, 'Item '.$id, $quantity, 1000, 1270, $vat, 1000, 270, 1270);
    }

    /**
     * @param  list<RemoteOrderLine>|null  $lines
     * @param  array<string, string>  $buyer
     */
    private function order(
        string $id,
        string $status = 'processing',
        string $modified = '2026-12-10 10:00:00',
        string $quantity = '2',
        string $productId = '10',
        string $currency = 'HUF',
        ?int $vat = 2700,
        ?int $grossTotal = null,
        ?int $netTotal = null,
        ?string $revision = null,
        ?array $lines = null,
        array $buyer = ['billing_email' => 'buyer@example.invalid'],
    ): RemoteOrder {
        $lines ??= [new RemoteOrderLine('line-1', 'product', $productId, 'SKU-'.$productId, 'Item', $quantity, 1000, 1270, $vat, 2000, 540, 2540)];
        $gross = array_sum(array_map(static fn (RemoteOrderLine $line): int => $line->lineGrossMinor, $lines)) + 1270;
        $net = array_sum(array_map(static fn (RemoteOrderLine $line): int => $line->lineNetMinor, $lines)) + 1000;
        $tax = array_sum(array_map(static fn (RemoteOrderLine $line): int => $line->lineTaxMinor, $lines)) + 270;

        return new RemoteOrder(
            externalId: $id,
            number: '#'.$id,
            externalStatus: $status,
            currencyCode: $currency,
            netTotalMinor: $netTotal ?? $net,
            taxTotalMinor: $tax,
            grossTotalMinor: $grossTotal ?? $gross,
            shippingGrossMinor: 1270,
            discountGrossMinor: 0,
            pricesIncludeTax: true,
            placedAt: CarbonImmutable::parse('2026-12-10 09:00:00', 'UTC'),
            modifiedAt: CarbonImmutable::parse($modified, 'UTC'),
            lines: $lines,
            buyer: $buyer,
            buyerNote: null,
            paymentMethodTitle: null,
            paidAt: null,
            revision: $revision,
        );
    }
}
