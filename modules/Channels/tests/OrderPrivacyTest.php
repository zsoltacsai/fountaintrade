<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Privacy\ChannelsRetentionRules;
use FountainTrade\Channels\Privacy\ChannelsTenantData;
use FountainTrade\Channels\Privacy\ExpiredOrderAnonymizer;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrderPrivacyTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
    }

    public function test_the_retention_rule_is_declared_and_has_an_anonymizer(): void
    {
        $ids = array_map(static fn ($rule): string => $rule->id, (new ChannelsRetentionRules)->rules());

        $this->assertSame([ExpiredOrderAnonymizer::RULE_ID], $ids);
        $this->assertSame(ExpiredOrderAnonymizer::RULE_ID, $this->app->make(ExpiredOrderAnonymizer::class)->ruleId());
    }

    public function test_the_export_contains_the_decrypted_buyer_of_the_tenant_only(): void
    {
        $this->order('1', '2026-01-01 10:00:00');
        $other = $this->otherTenantOrder();

        $export = $this->app->make(ChannelsTenantData::class)->collectForTenant($this->tenantId);

        $this->assertCount(1, $export->records);
        $this->assertSame('buyer@example.invalid', json_decode((string) $export->records[0]['buyer'], true)['billing_email']);
        $this->assertNotSame($other, $export->records[0]['id']);
    }

    public function test_the_expiry_clears_only_old_orders_of_the_tenant(): void
    {
        $old = $this->order('1', '2020-01-01 10:00:00');
        $fresh = $this->order('2', '2026-01-01 10:00:00');
        $other = $this->otherTenantOrder('2020-01-01 10:00:00');

        $outcome = $this->app->make(ExpiredOrderAnonymizer::class)->anonymizeBefore($this->tenantId, CarbonImmutable::parse('2024-01-01'));

        $this->assertSame(1, $outcome->anonymized);
        $this->assertNull(DB::table('channels_orders')->where('id', $old)->value('buyer'));
        $this->assertNotNull(DB::table('channels_orders')->where('id', $fresh)->value('buyer'));
        $this->assertNotNull(DB::table('channels_orders')->where('id', $other)->value('buyer'));
        $this->assertSame('1', (string) DB::table('channels_orders')->where('id', $old)->value('external_id'));
    }

    public function test_the_erasure_clears_the_buyer_of_the_tenant_and_keeps_the_amounts(): void
    {
        $id = $this->order('1', '2026-01-01 10:00:00');
        $other = $this->otherTenantOrder();

        DB::table('channels_orders')->where('id', $id)->update(['reject_reason' => 'free text', 'approved_by' => 5]);

        $this->app->make(ChannelsTenantData::class)->eraseTenant($this->tenantId);

        $this->assertNull(DB::table('channels_orders')->where('id', $id)->value('reject_reason'));
        $this->assertNull(DB::table('channels_orders')->where('id', $id)->value('approved_by'));

        $this->assertNull(DB::table('channels_orders')->where('id', $id)->value('buyer'));
        $this->assertNull(DB::table('channels_orders')->where('id', $id)->value('buyer_note'));
        $this->assertSame(1270, (int) DB::table('channels_orders')->where('id', $id)->value('gross_total'));
        $this->assertNotNull(DB::table('channels_orders')->where('id', $other)->value('buyer'));
    }

    private function order(string $externalId, string $placedAt): int
    {
        return $this->insert($this->tenantId, $this->connectionId, $externalId, $placedAt);
    }

    private function otherTenantOrder(string $placedAt = '2026-01-01 10:00:00'): int
    {
        $tenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $connection = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $tenant, 'connector' => 'fake', 'name' => 'Other shop', 'status' => 'active', 'mode' => 'shadow',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->insert($tenant, $connection, '9', $placedAt);
    }

    private function insert(int $tenantId, int $connectionId, string $externalId, string $placedAt): int
    {
        $order = new Order;
        $order->forceFill([
            'tenant_id' => $tenantId,
            'connection_id' => $connectionId,
            'external_id' => $externalId,
            'number' => '#'.$externalId,
            'external_status' => 'processing',
            'status' => Order::RECEIVED,
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'tax_total' => 270,
            'gross_total' => 1270,
            'shipping_gross' => 0,
            'discount_gross' => 0,
            'prices_include_tax' => true,
            'placed_at' => $placedAt,
            'external_modified_at' => $placedAt,
            'content_hash' => str_repeat('a', 64),
            'last_fetched_at' => $placedAt,
            'version' => 1,
            'buyer' => ['billing_email' => 'buyer@example.invalid'],
            'buyer_note' => 'note',
            'source' => 'poll',
            'first_received_at' => $placedAt,
        ])->saveQuietly();

        return $order->id;
    }
}
