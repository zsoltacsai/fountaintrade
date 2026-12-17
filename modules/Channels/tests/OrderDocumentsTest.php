<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Privacy\ChannelOrderPersonalDataSource;
use FountainTrade\Channels\Privacy\ChannelsTenantData;
use FountainTrade\Channels\Services\BuyerEmailHash;
use FountainTrade\Channels\Services\OrderDocuments;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrderDocumentsTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    private OrderDocuments $documents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareConnections();
        DB::table('core_countries')->insertOrIgnore([
            'code' => 'HU', 'name_hu' => 'Magyarország', 'name_en' => 'Hungary', 'default_currency' => 'HUF', 'default_locale' => 'hu',
            'default_timezone' => 'Europe/Budapest', 'capability_level' => 'full', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->enableFeature('channels.orders');
        $this->enableFeature('channels.order-documents');
        $this->enableFeature('invoicing.external-drafts');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->app->make(Entitlements::class)->enableModuleForTenant($this->tenantId, 'customers');
        $this->app->make(Entitlements::class)->enableModuleForTenant($this->tenantId, 'invoicing');
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
        $this->documents = $this->app->make(OrderDocuments::class);
    }

    public function test_the_buyer_is_linked_to_a_new_customer_with_the_source_marker_and_once_only(): void
    {
        $id = $this->order('1');

        $first = $this->documents->linkCustomer($id);
        $second = $this->documents->linkCustomer($id);

        $this->assertTrue($first->created);
        $this->assertFalse($second->created);
        $this->assertSame($first->customerId, $second->customerId);
        $this->assertSame($first->customerId, Order::query()->findOrFail($id)->customer_id);
        $row = DB::table('customers_customers')->where('id', $first->customerId)->first();
        $this->assertSame('channels', $row->source);
        $this->assertSame('order:'.$id, $row->source_reference);
    }

    public function test_a_second_order_of_the_same_buyer_reuses_the_customer(): void
    {
        $first = $this->documents->linkCustomer($this->order('1'));
        $second = $this->documents->linkCustomer($this->order('2'));

        $this->assertSame($first->customerId, $second->customerId);
        $this->assertSame(1, DB::table('customers_customers')->count());
    }

    public function test_an_invoice_draft_is_created_once_with_the_order_totals_and_is_not_issued(): void
    {
        $id = $this->order('1');

        $first = $this->documents->createInvoiceDraft($id);
        $second = $this->documents->createInvoiceDraft($id);

        $this->assertTrue($first->created);
        $this->assertFalse($second->created);
        $this->assertSame($first->invoiceId, $second->invoiceId);
        $this->assertSame($first->invoiceId, Order::query()->findOrFail($id)->invoice_id);
        $invoice = DB::table('invoicing_invoices')->where('id', $first->invoiceId)->first();
        $this->assertSame('draft', $invoice->status);
        $this->assertNull($invoice->invoice_number);
        $this->assertSame(3000, (int) $invoice->net_total);
        $this->assertSame(3810, (int) $invoice->gross_total);
        $this->assertSame('channels', $invoice->external_source);
        $this->assertSame('order-'.$id, $invoice->external_reference);
        $this->assertSame(1, DB::table('invoicing_invoices')->count());
    }

    public function test_an_existing_draft_is_adopted_when_the_order_lost_its_pointer(): void
    {
        $id = $this->order('1');
        $first = $this->documents->createInvoiceDraft($id);
        Order::query()->whereKey($id)->update(['invoice_id' => null]);

        $again = $this->documents->createInvoiceDraft($id);

        $this->assertFalse($again->created);
        $this->assertSame($first->invoiceId, $again->invoiceId);
        $this->assertSame(1, DB::table('invoicing_invoices')->count());
    }

    public function test_only_approved_orders_get_documents(): void
    {
        $id = $this->order('1', Order::RECEIVED);

        $this->assertReason('order_not_documentable', fn () => $this->documents->linkCustomer($id));
        $this->assertReason('order_not_documentable', fn () => $this->documents->createInvoiceDraft($id));
        $this->assertSame(0, DB::table('customers_customers')->count());
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_an_incomplete_buyer_creates_nothing(): void
    {
        $id = $this->order('1', buyer: ['billing_first_name' => 'Anna', 'billing_email' => 'anna@example.com']);

        $this->assertReason('buyer_incomplete', fn () => $this->documents->linkCustomer($id));
        $this->assertReason('buyer_incomplete', fn () => $this->documents->createInvoiceDraft($id));
        $this->assertSame(0, DB::table('customers_customers')->count());
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_inconsistent_totals_create_no_draft(): void
    {
        $id = $this->order('1');
        Order::query()->whereKey($id)->update(['gross_total' => 9999]);

        $this->assertReason('draft_totals_mismatch', fn () => $this->documents->createInvoiceDraft($id));
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
        $this->assertNull(Order::query()->findOrFail($id)->invoice_id);
    }

    public function test_a_line_without_a_usable_vat_rate_is_rejected(): void
    {
        $id = $this->order('1');
        DB::table('channels_order_lines')->where('order_id', $id)->update(['vat_rate_basis_points' => null]);

        $this->assertReason('draft_rejected', fn () => $this->documents->createInvoiceDraft($id));
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_a_tenant_without_the_customers_module_is_refused_and_nothing_is_stored(): void
    {
        $id = $this->order('1');
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'customers');

        $this->assertReason('customers_unavailable', fn () => $this->documents->linkCustomer($id));
        $this->assertNull(Order::query()->findOrFail($id)->customer_id);
        $this->assertSame(0, DB::table('customers_customers')->count());
    }

    public function test_the_disabled_flags_and_missing_entitlement_refuse_everything(): void
    {
        $id = $this->order('1');

        $this->disableFeature('channels.order-documents');
        $this->assertReason('feature_disabled', fn () => $this->documents->linkCustomer($id));
        $this->assertReason('feature_disabled', fn () => $this->documents->createInvoiceDraft($id));
        $this->enableFeature('channels.order-documents');

        $this->disableFeature('invoicing.external-drafts');
        $this->assertReason('invoicing_unavailable', fn () => $this->documents->createInvoiceDraft($id));
        $this->enableFeature('invoicing.external-drafts');

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'channels');
        $this->assertReason('module_not_entitled', fn () => $this->documents->linkCustomer($id));
        $this->assertReason('module_not_entitled', fn () => $this->documents->createInvoiceDraft($id));

        $this->assertSame(0, DB::table('customers_customers')->count());
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_an_actor_without_the_permission_is_refused(): void
    {
        $id = $this->order('1');
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Accountant));

        $this->expectException(AuthorizationException::class);

        try {
            $this->documents->createInvoiceDraft($id);
        } finally {
            $this->assertSame(0, DB::table('invoicing_invoices')->count());
        }
    }

    public function test_the_system_context_without_an_actor_runs_and_still_enforces_flag_and_entitlement(): void
    {
        $id = $this->order('1');
        $this->app->make('auth')->forgetGuards();
        $this->assertFalse(Auth::check());

        $linked = $this->documents->linkCustomer($id);
        $draft = $this->documents->createInvoiceDraft($id);

        $this->assertTrue($linked->created);
        $this->assertTrue($draft->created);
        $this->assertNull(DB::table('invoicing_invoices')->where('id', $draft->invoiceId)->value('actor_id'));

        $second = $this->order('2');
        $this->disableFeature('channels.order-documents');
        $this->assertReason('feature_disabled', fn () => $this->documents->createInvoiceDraft($second));
        $this->enableFeature('channels.order-documents');
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'channels');
        $this->assertReason('module_not_entitled', fn () => $this->documents->linkCustomer($second));
        $this->assertSame(1, DB::table('invoicing_invoices')->count());
    }

    public function test_an_order_of_another_tenant_is_not_found(): void
    {
        $id = $this->order('1');
        [$otherTenantId, $otherOwner] = $this->tenantWithMember();
        $this->app->make(ManagesTenantContext::class)->set((string) $otherTenantId);
        $this->actingAs($otherOwner);

        $this->assertReason('order_not_found', fn () => $this->documents->linkCustomer($id));
        $this->assertReason('order_not_found', fn () => $this->documents->createInvoiceDraft($id));
    }

    public function test_the_order_must_belong_to_the_given_connection(): void
    {
        $id = $this->order('1');
        $other = $this->connectionIn(ConnectionStatus::Active, 'Second shop')->id;

        $this->assertReason('order_not_found', fn () => $this->documents->linkCustomer($id, $other));
    }

    public function test_the_subject_export_finds_the_orders_by_customer_and_by_email(): void
    {
        $linked = $this->order('1');
        $byEmail = $this->order('2', email: 'ANNA@example.com ');
        $stranger = $this->order('3', email: 'other@example.com');
        $customerId = (int) $this->documents->linkCustomer($linked)->customerId;
        Order::query()->whereKey($stranger)->update(['customer_id' => null]);

        $export = $this->app->make(ChannelOrderPersonalDataSource::class)->collect(new PersonalDataSubject('customer', $customerId, $this->tenantId));

        $ids = array_map(static fn (array $record): int => (int) $record['id'], $export->records);
        sort($ids);
        $this->assertSame([$linked, $byEmail], $ids);
    }

    public function test_the_subject_export_does_not_cross_tenants(): void
    {
        $this->order('1');
        $customerId = (int) $this->documents->linkCustomer($this->order('2'))->customerId;
        [$otherTenantId] = $this->tenantWithMember();

        $export = $this->app->make(ChannelOrderPersonalDataSource::class)->collect(new PersonalDataSubject('customer', $customerId, $otherTenantId));

        $this->assertSame([], $export->records);
    }

    public function test_the_hash_is_salted_per_tenant_and_ignores_case_and_spaces(): void
    {
        $hash = $this->app->make(BuyerEmailHash::class);

        $this->assertSame($hash->for(1, 'anna@example.com'), $hash->for(1, '  ANNA@example.com'));
        $this->assertNotSame($hash->for(1, 'anna@example.com'), $hash->for(2, 'anna@example.com'));
        $this->assertNull($hash->for(1, '  '));
        $this->assertNull($hash->for(1, null));
    }

    public function test_the_rehash_command_fills_and_repairs_the_hashes(): void
    {
        $id = $this->order('1');
        $expected = Order::query()->findOrFail($id)->buyer_email_hash;
        Order::query()->whereKey($id)->update(['buyer_email_hash' => null]);

        $this->assertSame(0, Artisan::call('ft:channels:rehash-buyer-emails'));

        $this->assertSame($expected, Order::query()->findOrFail($id)->buyer_email_hash);
    }

    public function test_the_tenant_erasure_clears_the_hash_and_the_customer_link(): void
    {
        $id = $this->order('1');
        $this->documents->linkCustomer($id);

        $this->app->make(ChannelsTenantData::class)->eraseTenant($this->tenantId);

        $order = Order::query()->findOrFail($id);
        $this->assertNull($order->buyer_email_hash);
        $this->assertNull($order->customer_id);
        $this->assertNull($order->buyer);
    }

    private function assertReason(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected the reason '.$reason);
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    /**
     * @param  array<string, string>|null  $buyer
     */
    private function order(string $externalId, string $status = Order::APPROVED, ?array $buyer = null, string $email = 'anna@example.com'): int
    {
        $buyer ??= [
            'billing_first_name' => 'Anna',
            'billing_last_name' => 'Kovács',
            'billing_address_1' => 'Fő utca 1.',
            'billing_city' => 'Budapest',
            'billing_postcode' => '1051',
            'billing_country' => 'HU',
            'billing_email' => $email,
            'billing_phone' => '+36301234567',
        ];

        $order = new Order;
        $order->forceFill([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'external_id' => $externalId,
            'number' => '#'.$externalId,
            'external_status' => 'processing',
            'status' => $status,
            'currency_code' => 'HUF',
            'net_total' => 3000,
            'tax_total' => 810,
            'gross_total' => 3810,
            'shipping_gross' => 1270,
            'discount_gross' => 0,
            'prices_include_tax' => false,
            'placed_at' => now(),
            'external_modified_at' => now(),
            'content_hash' => str_repeat('a', 64),
            'last_fetched_at' => now(),
            'version' => 1,
            'source' => 'poll',
            'first_received_at' => now(),
            'buyer' => $buyer,
            'buyer_email_hash' => $this->app->make(BuyerEmailHash::class)->for($this->tenantId, $buyer['billing_email'] ?? null),
        ])->saveQuietly();

        DB::table('channels_order_lines')->insert([
            'tenant_id' => $this->tenantId, 'order_id' => $order->id, 'external_line_id' => 'line-0', 'kind' => 'product',
            'external_product_id' => '10', 'name' => 'Item', 'quantity' => '2', 'unit_price_net' => 1000,
            'unit_price_gross' => 1270, 'vat_rate_basis_points' => 2700, 'line_net' => 2000, 'line_tax' => 540, 'line_gross' => 2540,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $order->id;
    }
}
