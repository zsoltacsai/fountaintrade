<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Jobs\ProcessInboundEvent;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\OrderIngest;
use FountainTrade\Channels\Services\Webhooks;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Channels\Tests\Support\FakeConnector;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class WebhookReceiverTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        $this->travelBack();
        parent::tearDown();
    }

    private function world(bool $registered = true): void
    {
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        Queue::fake();

        $this->connectionId = $this->pairedConnection();

        if ($registered) {
            $this->app->make(Connections::class)->confirm($this->connectionId);
        }
    }

    private function pairedConnection(): int
    {
        $connection = $this->connectionIn(ConnectionStatus::Paired);
        $connection->forceFill(['last_verified_at' => now()])->save();

        return $connection->id;
    }

    private function key(int $registration = 0): string
    {
        return basename((string) parse_url($this->connector->registrations[$registration]['url'], PHP_URL_PATH));
    }

    private function secret(int $registration = 0): string
    {
        return $this->connector->registrations[$registration]['secret'];
    }

    private function body(string $deliveryId = 'd-1', string $orderId = '501', ?int $signedAt = null, ?string $nonce = null): string
    {
        return (string) json_encode(array_filter([
            'id' => $deliveryId,
            'topic' => 'order.updated',
            'resource' => 'order',
            'resource_id' => $orderId,
            'signed_at' => $signedAt,
            'nonce' => $nonce,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * @return TestResponse<Response>
     */
    private function deliver(string $key, string $body, ?string $secret, string $contentType = 'application/json'): TestResponse
    {
        $server = ['CONTENT_TYPE' => $contentType];

        if ($secret !== null) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', FakeConnector::SIGNATURE_HEADER))] = FakeConnector::signature($body, $secret);
        }

        return $this->call('POST', '/api/channels/v1/hooks/'.$key, [], [], [], $server, $body);
    }

    private function command(string $command): PendingCommand
    {
        $pending = $this->artisan($command);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    private function events(): int
    {
        return DB::table('channels_inbound_events')->count();
    }

    public function test_activating_a_connection_registers_the_webhooks_and_stores_only_a_key_hash(): void
    {
        $this->world();

        $connection = Connection::query()->findOrFail($this->connectionId);

        $this->assertCount(1, $this->connector->registrations);
        $this->assertCount(3, $this->connector->registeredWebhooks());
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $this->key());
        $this->assertSame(hash('sha256', $this->key()), $connection->webhook_key_hash);
        $this->assertSame($this->secret(), $connection->webhook_secrets['current'] ?? null);
        $this->assertCount(3, $connection->settings['webhooks']['ids'] ?? []);
        $this->assertStringContainsString('/api/channels/v1/hooks/', $this->connector->registrations[0]['url']);
    }

    public function test_nothing_is_registered_while_the_orders_flag_is_off(): void
    {
        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->pairedConnection();

        $this->app->make(Connections::class)->confirm($this->connectionId);

        $this->assertSame([], $this->connector->registrations);
        $this->assertNull(Connection::query()->findOrFail($this->connectionId)->webhook_key_hash);
        $this->assertSame(ConnectionStatus::Active, Connection::query()->findOrFail($this->connectionId)->status);
    }

    public function test_a_failed_registration_does_not_block_the_activation_and_leaves_no_key(): void
    {
        $this->prepareConnections();
        $this->enableFeature('channels.orders');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->pairedConnection();
        $this->connector->failure = ConnectorFailureReason::Unavailable;

        $this->app->make(Connections::class)->confirm($this->connectionId);

        $connection = Connection::query()->findOrFail($this->connectionId);
        $this->assertSame(ConnectionStatus::Active, $connection->status);
        $this->assertNull($connection->webhook_key_hash);
        $this->assertNull($connection->webhook_secrets);
        $this->assertSame('webhook_registration_failed', $connection->settings['webhooks']['warning'] ?? null);
    }

    public function test_a_signed_delivery_is_logged_without_its_body_and_queued_once(): void
    {
        $this->world();

        $response = $this->deliver($this->key(), $this->body(), $this->secret());

        $response->assertOk()->assertJson(['received' => true]);
        $row = (array) DB::table('channels_inbound_events')->first();
        $this->assertSame($this->connectionId, (int) $row['connection_id']);
        $this->assertSame($this->tenantId, (int) $row['tenant_id']);
        $this->assertSame('d-1', $row['delivery_id']);
        $this->assertSame('order.updated', $row['topic']);
        $this->assertSame('501', $row['external_id']);
        $this->assertSame('received', $row['status']);
        $this->assertStringNotContainsString('resource_id', json_encode($row, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($this->secret(), json_encode($row, JSON_THROW_ON_ERROR));
        Queue::assertPushed(ProcessInboundEvent::class, 1);
    }

    public function test_a_processed_delivery_sent_again_leaves_one_row_and_one_job(): void
    {
        $this->world();

        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();
        (new ProcessInboundEvent($this->tenantId, (int) DB::table('channels_inbound_events')->value('id')))->handle($this->app->make(OrderIngest::class));
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();

        $this->assertSame(1, $this->events());
        Queue::assertPushed(ProcessInboundEvent::class, 1);
    }

    public function test_a_delivery_id_seen_before_with_another_body_adds_no_row(): void
    {
        $this->world();

        $this->deliver($this->key(), $this->body('d-1', '501'), $this->secret())->assertOk();
        (new ProcessInboundEvent($this->tenantId, (int) DB::table('channels_inbound_events')->value('id')))->handle($this->app->make(OrderIngest::class));
        $this->deliver($this->key(), $this->body('d-1', '999'), $this->secret())->assertOk();

        $this->assertSame(1, $this->events());
        $this->assertSame('501', DB::table('channels_inbound_events')->value('external_id'));
        Queue::assertPushed(ProcessInboundEvent::class, 1);
    }

    public function test_a_redelivery_of_a_received_event_adds_no_row_and_does_not_double_queue_it(): void
    {
        $this->world();

        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();

        $this->assertSame(1, $this->events());
        Queue::assertPushed(ProcessInboundEvent::class, 1);
    }

    public function test_the_maintenance_requeues_stale_received_events_and_prunes_old_ones(): void
    {
        $this->world();
        $this->deliver($this->key(), $this->body('fresh'), $this->secret())->assertOk();
        $this->deliver($this->key(), $this->body('stale'), $this->secret())->assertOk();
        $this->deliver($this->key(), $this->body('old', '700'), $this->secret())->assertOk();
        DB::table('channels_inbound_events')->where('delivery_id', 'stale')->update(['received_at' => now()->subMinutes(10)]);
        DB::table('channels_inbound_events')->where('delivery_id', 'old')->update(['received_at' => now()->subDays(31), 'status' => 'ignored']);
        Queue::fake();

        $this->command('ft:channels:inbound:maintain')->assertSuccessful();

        Queue::assertPushed(ProcessInboundEvent::class, 1);
        $this->assertSame(0, DB::table('channels_inbound_events')->where('delivery_id', 'old')->count());
        $this->assertSame(2, $this->events());
    }

    public function test_a_wrong_signature_is_answered_exactly_like_an_unknown_key(): void
    {
        $this->world();

        $response = $this->deliver($this->key(), $this->body(), 'not-the-secret');
        $unknown = $this->deliver(str_repeat('b', 32), $this->body(), 'not-the-secret');

        $response->assertNotFound();
        $this->assertSame($unknown->getStatusCode(), $response->getStatusCode());
        $this->assertSame((string) $unknown->getContent(), (string) $response->getContent());
        $this->assertStringNotContainsString($this->secret(), (string) $response->getContent());
        $this->assertSame(0, $this->events());
        Queue::assertNothingPushed();
    }

    public function test_a_missing_signature_is_answered_exactly_like_an_unknown_key(): void
    {
        $this->world();

        $this->deliver($this->key(), $this->body(), null)->assertNotFound();
        $this->assertSame(0, $this->events());
    }

    public function test_unknown_keys_revoked_connections_and_a_disabled_flag_look_the_same(): void
    {
        $this->world();
        $key = $this->key();
        $unknown = $this->deliver(str_repeat('a', 32), $this->body(), $this->secret());
        $responses = [$unknown, $this->deliver('short', $this->body(), $this->secret()), $this->deliver($key, $this->body(), 'wrong')];

        $this->disableFeature('channels.orders');
        $responses[] = $this->deliver($key, $this->body(), $this->secret());
        $this->enableFeature('channels.orders');

        $this->app->make(Connections::class)->revoke($this->connectionId, 'other');
        $responses[] = $this->deliver($key, $this->body(), $this->secret());

        foreach ($responses as $response) {
            $response->assertNotFound();
            $this->assertSame((string) $unknown->getContent(), (string) $response->getContent());
        }

        $this->assertSame(0, $this->events());
    }

    public function test_an_unknown_key_runs_the_same_connector_verification_path(): void
    {
        $this->world();

        $this->deliver(str_repeat('d', 32), $this->body(), $this->secret())->assertNotFound();
        $this->assertSame(1, $this->connector->calls('verifyWebhook'));

        $this->deliver('short', $this->body(), $this->secret())->assertNotFound();
        $this->assertSame(2, $this->connector->calls('verifyWebhook'));

        $this->disableFeature('channels.orders');
        $this->deliver($this->key(), $this->body(), $this->secret())->assertNotFound();
        $this->assertSame(3, $this->connector->calls('verifyWebhook'));
        $this->enableFeature('channels.orders');

        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();
        $this->assertSame(4, $this->connector->calls('verifyWebhook'));
    }

    public function test_a_disabled_connector_flag_answers_like_an_unknown_key_and_processes_nothing(): void
    {
        $this->world();
        $this->connector->requiredFlag = 'channels.stock-sync';
        $this->disableFeature('channels.stock-sync');
        $unknown = $this->deliver(str_repeat('e', 32), $this->body(), $this->secret());

        $blocked = $this->deliver($this->key(), $this->body(), $this->secret());

        $blocked->assertNotFound();
        $this->assertSame((string) $unknown->getContent(), (string) $blocked->getContent());
        $this->assertSame(0, $this->events());
        $this->assertSame(2, $this->connector->calls('verifyWebhook'));

        $this->enableFeature('channels.stock-sync');
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();
        $this->assertSame(1, $this->events());
    }

    public function test_a_body_over_one_megabyte_is_a_413(): void
    {
        $this->world();

        $this->deliver($this->key(), str_repeat('x', 1_048_577), $this->secret())->assertStatus(413);
        $this->assertSame(0, $this->events());
    }

    public function test_the_unsigned_creation_ping_is_accepted_and_dropped(): void
    {
        $this->world();

        $this->deliver($this->key(), 'webhook_id=1', null, 'application/x-www-form-urlencoded')->assertOk();

        $this->assertSame(0, $this->events());
        Queue::assertNothingPushed();
    }

    public function test_the_endpoint_is_stateless_and_outside_the_csrf_protected_routes(): void
    {
        $this->world();
        $good = $this->deliver($this->key(), $this->body(), $this->secret());
        $bad = $this->deliver($this->key(), $this->body('d-2'), 'wrong');

        foreach ([$good, $bad] as $response) {
            $this->assertCount(0, $response->headers->getCookies());
            $this->assertNull($response->headers->get('Set-Cookie'));
        }

        $route = Route::getRoutes()->getByName('channels.hooks.receive');
        $this->assertNotNull($route);
        $this->assertNotContains('web', $route->gatherMiddleware());
    }

    public function test_a_connection_key_never_reaches_another_tenants_data(): void
    {
        $this->world();
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherSecret = 'other-tenant-secret';
        $otherKey = bin2hex(random_bytes(16));
        $otherConnection = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Other shop', 'status' => 'active', 'mode' => 'live',
            'base_url' => 'https://other.example.com', 'webhook_key_hash' => hash('sha256', $otherKey), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->deliver($this->key(), $this->body(), $otherSecret)->assertNotFound();
        $this->deliver($this->key(), $this->body('d-9'), $this->secret())->assertOk();

        $this->assertSame(0, DB::table('channels_inbound_events')->where('connection_id', $otherConnection)->count());
        $this->assertSame(1, DB::table('channels_inbound_events')->where('connection_id', $this->connectionId)->where('tenant_id', $this->tenantId)->count());
        $this->deliver($otherKey, $this->body('d-10'), $this->secret())->assertNotFound();
    }

    public function test_repeated_bad_signatures_raise_one_audited_event_and_never_log_the_secret(): void
    {
        $this->world();
        $raised = [];
        Event::listen(ConnectionChanged::class, static function (ConnectionChanged $event) use (&$raised): void {
            if ($event->action === 'webhook_signature_failed') {
                $raised[] = $event;
            }
        });

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->deliver($this->key(), $this->body('d-'.$attempt), 'wrong')->assertNotFound();
        }

        $this->assertCount(1, $raised);
        $this->assertNull($raised[0]->actorId);
        $this->assertStringNotContainsString($this->secret(), json_encode($raised[0]->toAuditContext(), JSON_THROW_ON_ERROR));
    }

    public function test_rotation_keeps_the_old_secret_and_key_for_a_day_and_then_drops_them(): void
    {
        $this->world();
        $oldKey = $this->key();
        $oldSecret = $this->secret();
        $service = $this->app->make(Webhooks::class);

        $service->rotate($this->connectionId);

        $newKey = $this->key(1);
        $newSecret = $this->secret(1);
        $this->assertNotSame($oldKey, $newKey);
        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertCount(3, $this->connector->registeredWebhooks());
        $this->deliver($oldKey, $this->body('r-1'), $oldSecret)->assertOk();
        $this->deliver($newKey, $this->body('r-2'), $newSecret)->assertOk();
        $this->deliver($newKey, $this->body('r-3'), $oldSecret)->assertOk();

        $this->travel(25)->hours();
        $this->assertSame(1, $service->pruneExpired());

        $this->deliver($oldKey, $this->body('r-4'), $oldSecret)->assertNotFound();
        $this->deliver($newKey, $this->body('r-5'), $oldSecret)->assertNotFound();
        $this->deliver($newKey, $this->body('r-6'), $newSecret)->assertOk();
        $this->assertNull(Connection::query()->findOrFail($this->connectionId)->webhook_secrets['previous'] ?? null);
    }

    public function test_a_second_rotation_inside_the_overlap_is_refused(): void
    {
        $this->world();
        $service = $this->app->make(Webhooks::class);
        $service->rotate($this->connectionId);

        try {
            $service->rotate($this->connectionId);
            $this->fail('A second rotation ran inside the overlap.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('rotation_in_progress', $exception->reason);
        }
    }

    public function test_a_failed_rotation_keeps_the_previous_key_and_secret_working(): void
    {
        $this->world();
        $oldKey = $this->key();
        $oldSecret = $this->secret();
        $this->connector->failure = ConnectorFailureReason::Unavailable;

        try {
            $this->app->make(Webhooks::class)->rotate($this->connectionId);
            $this->fail('The rotation should have failed.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('webhook_rotation_failed', $exception->reason);
        }

        $this->connector->failure = null;
        $connection = Connection::query()->findOrFail($this->connectionId);
        $this->assertSame(hash('sha256', $oldKey), $connection->webhook_key_hash);
        $this->assertNull($connection->webhook_previous_key_hash);
        $this->assertSame('webhook_rotation_failed', $connection->settings['webhooks']['warning'] ?? null);
        $this->deliver($oldKey, $this->body('f-1'), $oldSecret)->assertOk();
    }

    public function test_rotation_is_gated_by_permission_flag_and_tenant(): void
    {
        $this->world();
        $service = $this->app->make(Webhooks::class);
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreign = (int) DB::table('channels_connections')->insertGetId([
            'tenant_id' => $otherTenant, 'connector' => 'fake', 'name' => 'Other shop', 'status' => 'active', 'mode' => 'live',
            'base_url' => 'https://other.example.com', 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $service->rotate($foreign);
            $this->fail('A foreign connection was reachable.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        $this->disableFeature('channels.orders');

        try {
            $service->rotate($this->connectionId);
            $this->fail('The flag was not enforced.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }

        $this->enableFeature('channels.orders');
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Manager));
        $this->expectException(AuthorizationException::class);
        $service->rotate($this->connectionId);
    }

    public function test_revoking_removes_the_store_webhooks_and_every_key(): void
    {
        $this->world();
        $key = $this->key();

        $this->app->make(Connections::class)->revoke($this->connectionId, 'no_longer_used');

        $connection = Connection::query()->findOrFail($this->connectionId);
        $this->assertSame([], $this->connector->registeredWebhooks());
        $this->assertNull($connection->webhook_key_hash);
        $this->assertNull($connection->webhook_previous_key_hash);
        $this->assertNull($connection->webhook_secrets);
        $this->assertArrayNotHasKey('webhooks', $connection->settings ?? []);
        $this->deliver($key, $this->body(), $this->secret())->assertNotFound();
    }

    public function test_a_signature_with_timestamp_and_nonce_is_held_to_the_window_and_single_use(): void
    {
        $this->world();
        $this->connector->signedWithTimestampAndNonce = true;
        $key = $this->key();
        $secret = $this->secret();

        $this->deliver($key, $this->body('t-1', signedAt: now()->getTimestamp() - 1000, nonce: 'n-1'), $secret)->assertNotFound();
        $this->deliver($key, $this->body('t-2', signedAt: now()->getTimestamp() + 1000, nonce: 'n-2'), $secret)->assertNotFound();
        $this->deliver($key, $this->body('t-3', signedAt: now()->getTimestamp()), $secret)->assertNotFound();
        $this->deliver($key, $this->body('t-4', signedAt: now()->getTimestamp(), nonce: 'n-4'), $secret)->assertOk();
        $this->deliver($key, $this->body('t-5', signedAt: now()->getTimestamp(), nonce: 'n-4'), $secret)->assertNotFound();
        $this->assertSame(1, $this->events());
    }

    public function test_processing_closes_the_event_and_rereads_one_order_once_per_ten_seconds(): void
    {
        $this->world();
        $this->enableFeature('channels.orders');
        $this->deliver($this->key(), $this->body('p-1'), $this->secret())->assertOk();
        $this->deliver($this->key(), $this->body('p-2'), $this->secret())->assertOk();
        $this->deliver($this->key(), $this->body('p-3', orderId: '777'), $this->secret())->assertOk();
        $ids = InboundEvent::query()->orderBy('id')->pluck('id')->all();

        foreach ($ids as $id) {
            (new ProcessInboundEvent($this->tenantId, (int) $id))->handle($this->app->make(OrderIngest::class));
        }

        $events = InboundEvent::query()->orderBy('id')->get();
        $this->assertSame(['processed', 'ignored', 'processed'], $events->pluck('status')->all());
        $this->assertNotNull($events[0]->reread_at);
        $this->assertNull($events[1]->reread_at);
        $this->assertNotNull($events[2]->reread_at);

        $this->travel(11)->seconds();
        $this->deliver($this->key(), $this->body('p-4'), $this->secret())->assertOk();
        (new ProcessInboundEvent($this->tenantId, (int) InboundEvent::query()->latest('id')->value('id')))->handle($this->app->make(OrderIngest::class));
        $this->assertNotNull(InboundEvent::query()->latest('id')->first()?->reread_at);
    }

    public function test_the_job_cannot_touch_another_tenants_event(): void
    {
        $this->world();
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();
        $eventId = (int) DB::table('channels_inbound_events')->value('id');
        $otherTenant = (int) DB::table('tenants')->insertGetId([
            'name' => 'Other', 'slug' => 'other-'.bin2hex(random_bytes(4)), 'country_code' => 'HU', 'currency_code' => 'HUF',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app->make(ManagesTenantContext::class)->set((string) $otherTenant);

        (new ProcessInboundEvent($otherTenant, $eventId))->handle($this->app->make(OrderIngest::class));

        $this->assertSame('received', DB::table('channels_inbound_events')->where('id', $eventId)->value('status'));
    }

    public function test_the_doctor_reports_the_webhook_state_without_secrets(): void
    {
        $this->world();
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();

        $this->command('ft:channels:doctor')
            ->expectsOutputToContain('registered=yes hooks=3')
            ->assertSuccessful();

        $this->app->make(ManagesTenantContext::class)->set((string) $this->tenantId);
        Connection::query()->findOrFail($this->connectionId)->forceFill(['webhook_key_hash' => null])->save();

        $this->command('ft:channels:doctor')
            ->expectsOutputToContain('webhooks_missing')
            ->assertFailed();
    }

    public function test_a_body_past_the_limit_is_refused_whatever_the_content_length_header_claims(): void
    {
        $this->world();
        $body = str_repeat('x', 1_048_577);

        $this->call('POST', '/api/channels/v1/hooks/'.$this->key(), [], [], [], ['CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => '10'], $body)->assertStatus(413);
        $this->call('POST', '/api/channels/v1/hooks/'.$this->key(), [], [], [], ['CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => '2000000'], 'small')->assertStatus(413);
        $this->assertSame(0, $this->events());
    }

    public function test_the_creation_ping_gets_the_same_answer_for_any_key_and_nothing_else_does(): void
    {
        $this->world();

        $known = $this->deliver($this->key(), 'webhook_id=1', null, 'application/x-www-form-urlencoded');
        $unknown = $this->deliver(str_repeat('c', 32), 'webhook_id=1', null, 'application/x-www-form-urlencoded');

        $known->assertOk();
        $this->assertSame((string) $known->getContent(), (string) $unknown->getContent());
        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->deliver($this->key(), 'webhook_id=1', null, 'application/json')->assertNotFound();
        $this->assertSame(0, $this->events());
    }

    public function test_the_webhook_secrets_are_stored_encrypted_and_never_logged(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = json_encode([$event->message, $event->context]);
        });
        $this->world();
        $oldSecret = $this->secret();
        $this->app->make(Webhooks::class)->rotate($this->connectionId);
        $this->deliver($this->key(1), $this->body(), 'wrong');
        $this->deliver($this->key(1), $this->body('d-2'), $this->secret(1))->assertOk();

        $raw = (string) DB::table('channels_connections')->where('id', $this->connectionId)->value('webhook_secrets');
        $this->assertNotSame('', $raw);

        foreach ([$oldSecret, $this->secret(1), $this->key(), $this->key(1)] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
            $this->assertStringNotContainsString($plain, (string) DB::table('channels_connections')->where('id', $this->connectionId)->value('webhook_key_hash'));
            $this->assertStringNotContainsString($plain, implode("\n", $logged));
        }

        $this->assertSame($this->secret(1), Connection::query()->findOrFail($this->connectionId)->webhook_secrets['current'] ?? null);
    }

    public function test_the_purger_clears_the_inbound_log(): void
    {
        $this->world();
        $this->deliver($this->key(), $this->body(), $this->secret())->assertOk();

        $this->app->make(ChannelsDataPurger::class)->purge($this->tenantId);

        $this->assertSame(0, $this->events());
    }
}
