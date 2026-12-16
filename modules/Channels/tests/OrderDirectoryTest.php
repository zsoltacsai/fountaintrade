<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ChannelOrderDirectory;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OrderDirectoryTest extends TestCase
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
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
    }

    public function test_the_list_filters_and_pages_and_hides_the_buyer(): void
    {
        $this->order('1', 'received');
        $this->order('2', 'needs_attention');
        $this->order('3', 'received');

        $directory = $this->app->make(ChannelOrderDirectory::class);
        $page = $directory->list(status: 'received', page: 1, perPage: 1);

        $this->assertSame(2, $page->total);
        $this->assertCount(1, $page->items);
        $this->assertSame('#3', $page->items[0]->number);
        $this->assertCount(1, $directory->list(number: '#2')->items);
        $this->assertSame(ChannelOrderDirectory::MAX_PER_PAGE, $directory->list(perPage: 100000)->perPage);
        $this->assertStringNotContainsString('buyer@example.invalid', (string) json_encode($page));
    }

    public function test_the_detail_carries_the_decrypted_buyer(): void
    {
        $id = $this->order('1', 'received');

        $detail = $this->app->make(ChannelOrderDirectory::class)->find($id);

        $this->assertSame('buyer@example.invalid', $detail->buyer['billing_email']);
    }

    public function test_an_order_of_another_tenant_is_not_found(): void
    {
        $id = $this->order('1', 'received');
        [$otherTenant, $owner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($owner);

        try {
            $this->app->make(ChannelOrderDirectory::class)->find($id);
            $this->fail('A foreign order was returned.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('order_not_found', $exception->reason);
        }

        $this->assertSame(0, $this->app->make(ChannelOrderDirectory::class)->list()->total);
    }

    public function test_the_detail_can_be_pinned_to_its_connection(): void
    {
        $id = $this->order('1', 'received');
        $other = $this->connectionIn(ConnectionStatus::Active, 'Second shop')->id;

        try {
            $this->app->make(ChannelOrderDirectory::class)->find($id, $other);
            $this->fail('An order of another connection was returned.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('order_not_found', $exception->reason);
        }

        $this->assertSame($id, $this->app->make(ChannelOrderDirectory::class)->find($id, $this->connectionId)->summary->id);
    }

    public function test_a_member_without_the_permission_is_refused(): void
    {
        $this->order('1', 'received');
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Cashier));

        $this->expectException(AuthorizationException::class);

        $this->app->make(ChannelOrderDirectory::class)->list();
    }

    public function test_the_directory_is_closed_when_the_flag_is_off(): void
    {
        $this->disableFeature('channels.orders');

        try {
            $this->app->make(ChannelOrderDirectory::class)->list();
            $this->fail('The flag was not checked.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }
    }

    private function order(string $externalId, string $status): int
    {
        $order = new Order;
        $order->forceFill([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'external_id' => $externalId,
            'number' => '#'.$externalId,
            'external_status' => 'processing',
            'status' => $status,
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'tax_total' => 270,
            'gross_total' => 1270,
            'shipping_gross' => 0,
            'discount_gross' => 0,
            'prices_include_tax' => true,
            'placed_at' => now()->addMinutes((int) $externalId),
            'external_modified_at' => now(),
            'content_hash' => str_repeat('a', 64),
            'last_fetched_at' => now(),
            'version' => 1,
            'buyer' => ['billing_email' => 'buyer@example.invalid'],
            'source' => 'poll',
            'first_received_at' => now(),
        ])->saveQuietly();

        return $order->id;
    }
}
