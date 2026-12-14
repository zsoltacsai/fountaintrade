<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectionDirectory;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\ConnectionDetail;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Channels\Tests\Support\FakeConnector;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

final class ConnectionsServiceTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private Connections $service;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->service = $this->app->make(Connections::class);
    }

    /**
     * @return array<string, array{ConnectionStatus, string, ConnectionStatus|string}>
     */
    public static function transitions(): array
    {
        $rows = [
            'pending' => ['pair' => 'paired', 'verify' => 'x', 'confirm' => 'x', 'pause' => 'x', 'resume' => 'x', 'revoke' => 'revoked'],
            'paired' => ['pair' => 'paired', 'verify' => 'paired', 'confirm' => 'verification_required', 'pause' => 'x', 'resume' => 'x', 'revoke' => 'revoked'],
            'active' => ['pair' => 'x', 'verify' => 'active', 'confirm' => 'active', 'pause' => 'paused', 'resume' => 'active', 'revoke' => 'revoked'],
            'paused' => ['pair' => 'x', 'verify' => 'x', 'confirm' => 'x', 'pause' => 'paused', 'resume' => 'active', 'revoke' => 'revoked'],
            'degraded' => ['pair' => 'x', 'verify' => 'active', 'confirm' => 'x', 'pause' => 'paused', 'resume' => 'x', 'revoke' => 'revoked'],
            'auth_failed' => ['pair' => 'paired', 'verify' => 'x', 'confirm' => 'x', 'pause' => 'x', 'resume' => 'x', 'revoke' => 'revoked'],
            'revoked' => ['pair' => 'x', 'verify' => 'x', 'confirm' => 'x', 'pause' => 'x', 'resume' => 'x', 'revoke' => 'revoked'],
        ];

        $cases = [];

        foreach ($rows as $from => $actions) {
            foreach ($actions as $action => $result) {
                $cases["$from + $action"] = [ConnectionStatus::from($from), $action, $result];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_the_state_machine_table(ConnectionStatus $from, string $action, string $expected): void
    {
        $connection = $this->connectionIn($from);

        try {
            $result = match ($action) {
                'pair' => $this->service->pair($connection->id, $this->credentials()),
                'verify' => $this->service->verify($connection->id),
                'confirm' => $this->service->confirm($connection->id),
                'pause' => $this->service->pause($connection->id, 'manual'),
                'resume' => $this->service->resume($connection->id),
                'revoke' => $this->service->revoke($connection->id, 'other'),
                default => $this->fail('Unknown action '.$action),
            };
        } catch (InvalidChannelOperation $exception) {
            $this->assertContains($expected, ['x', 'verification_required']);
            $this->assertSame($expected === 'x' ? 'invalid_transition' : 'verification_required', $exception->reason);
            $this->assertSame($from, $connection->fresh()->status);

            return;
        }

        $this->assertNotSame('x', $expected);
        $this->assertSame($expected, $result->status->value);
    }

    public function test_repeating_an_idempotent_call_records_no_new_event(): void
    {
        $paused = $this->connectionIn(ConnectionStatus::Paused);
        $active = $this->connectionIn(ConnectionStatus::Active, 'Second');
        $revoked = $this->connectionIn(ConnectionStatus::Revoked, 'Third');
        Event::fake([ConnectionChanged::class]);

        $this->service->pause($paused->id, 'manual');
        $this->service->resume($active->id);
        $this->service->confirm($active->id);
        $this->service->revoke($revoked->id, 'other');

        Event::assertNotDispatched(ConnectionChanged::class);
    }

    public function test_a_connection_becomes_active_only_after_verification_and_confirmation(): void
    {
        $connection = $this->service->create('fake', 'Shop', 'https://shop.example.com');
        $this->assertSame(ConnectionStatus::Pending, $connection->status);

        $this->service->pair($connection->id, $this->credentials());
        $this->assertSame(ConnectionStatus::Paired, $this->service->get($connection->id)->status);

        try {
            $this->service->confirm($connection->id);
            $this->fail('Confirmation without verification was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('verification_required', $exception->reason);
        }

        $verified = $this->service->verify($connection->id);
        $this->assertSame(ConnectionStatus::Paired, $verified->status);
        $this->assertSame('Fake store', $verified->storeName);
        $this->assertSame('HUF', $verified->storeCurrency);

        $this->assertSame(ConnectionStatus::Active, $this->service->confirm($connection->id)->status);
    }

    public function test_pairing_again_clears_the_verification(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Paired);
        $this->service->verify($connection->id);

        $this->service->pair($connection->id, $this->credentials());

        $this->assertNull($this->service->get($connection->id)->lastVerifiedAt);
        $this->expectException(InvalidChannelOperation::class);
        $this->service->confirm($connection->id);
    }

    public function test_revoking_deletes_the_secrets_and_a_re_pairing_does_not_exist(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);
        DB::table('channels_connections')->where('id', $connection->id)->update(['webhook_secrets' => 'x', 'webhook_key_hash' => 'hash']);

        $this->service->revoke($connection->id, 'security');

        $row = DB::table('channels_connections')->where('id', $connection->id)->first();
        $this->assertNull($row->credentials);
        $this->assertNull($row->credentials_fingerprint);
        $this->assertNull($row->webhook_secrets);
        $this->assertNull($row->webhook_key_hash);
        $this->assertNotNull($row->revoked_at);

        $calls = $this->connector->calls('verify');

        try {
            $this->service->verify($connection->id);
            $this->fail('A revoked connection was verified.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('invalid_transition', $exception->reason);
        }

        $this->assertSame($calls, $this->connector->calls('verify'));
    }

    public function test_a_connection_that_lost_its_access_keeps_its_id_when_paired_again(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::AuthFailed);

        $paired = $this->service->pair($connection->id, ['api_key' => 'new-key-9999', 'api_secret' => 'new-secret-0000']);

        $this->assertSame($connection->id, $paired->id);
        $this->assertSame('…9999', $paired->credentialsFingerprint);
    }

    public function test_the_credentials_are_stored_encrypted(): void
    {
        $connection = $this->service->create('fake', 'Shop', 'https://shop.example.com');
        $this->service->pair($connection->id, $this->credentials());

        $raw = (string) DB::table('channels_connections')->where('id', $connection->id)->value('credentials');

        $this->assertStringNotContainsString('key-canary-1234', $raw);
        $this->assertStringNotContainsString('secret-canary-5678', $raw);
        $access = Connection::query()->findOrFail($connection->id)->access(new OutboundTarget('https://shop.example.com', 'shop.example.com', '93.184.216.34'));
        $this->assertSame('key-canary-1234', $access->credential('api_key'));
        $this->assertSame('secret-canary-5678', $access->credential('api_secret'));
    }

    public function test_pairing_rejects_missing_extra_and_oversized_credentials(): void
    {
        $connection = $this->service->create('fake', 'Shop', 'https://shop.example.com');

        foreach ([
            ['api_key' => 'only'],
            ['api_key' => 'a', 'api_secret' => ''],
            ['api_key' => 'a', 'api_secret' => 'b', 'extra' => 'c'],
            ['api_key' => ['x'], 'api_secret' => 'b'],
            ['api_key' => str_repeat('a', 300), 'api_secret' => 'b'],
        ] as $credentials) {
            try {
                $this->service->pair($connection->id, $credentials);
                $this->fail('Invalid credentials were accepted.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('invalid_credentials', $exception->reason);
            }
        }

        $this->assertSame(ConnectionStatus::Pending, $this->service->get($connection->id)->status);
    }

    public function test_an_unsafe_address_is_refused_before_any_outbound_call(): void
    {
        $this->resolver->hosts['evil.example.com'] = ['10.0.0.1'];
        $lookups = $this->resolver->lookups;

        foreach (['https://evil.example.com', 'http://shop.example.com', 'https://127.0.0.1'] as $url) {
            try {
                $this->service->create('fake', 'Evil', $url);
                $this->fail('An unsafe address was accepted.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('blocked_address', $exception->reason);
            }
        }

        $this->assertSame(0, Connection::query()->count());
        $this->assertSame(0, $this->connector->calls('verify'));
        $this->assertGreaterThan($lookups, $this->resolver->lookups);
    }

    public function test_an_address_that_turned_private_after_creation_is_not_contacted(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);
        $this->resolver->hosts['shop.example.com'] = ['192.168.0.10'];

        try {
            $this->service->verify($connection->id);
            $this->fail('A private address was contacted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('blocked_address', $exception->reason);
        }

        $this->assertSame(0, $this->connector->calls('verify'));
    }

    public function test_the_connection_limit_follows_the_plan(): void
    {
        $this->service->create('fake', 'First', 'https://shop.example.com');

        try {
            $this->service->create('fake', 'Second', 'https://other.example.com');
            $this->fail('The limit was not enforced.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('limit_exceeded', $exception->reason);
        }

        $this->assertSame(1, Connection::query()->count());
    }

    public function test_a_revoked_connection_frees_its_place_under_the_limit(): void
    {
        $first = $this->service->create('fake', 'First', 'https://shop.example.com');
        $this->service->revoke($first->id, 'no_longer_used');

        $second = $this->service->create('fake', 'Second', 'https://other.example.com');

        $this->assertNotSame($first->id, $second->id);
    }

    public function test_the_premium_plan_allows_three_connections(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Premium);
        $this->actAsTenant($tenantId);
        $this->actingAs($owner);

        foreach (['A', 'B', 'C'] as $name) {
            $this->service->create('fake', $name, 'https://shop.example.com');
        }

        $this->expectException(InvalidChannelOperation::class);
        $this->service->create('fake', 'D', 'https://shop.example.com');
    }

    public function test_invalid_names_and_reasons_are_refused(): void
    {
        foreach (['', '   ', str_repeat('x', 121)] as $name) {
            try {
                $this->service->create('fake', $name, 'https://shop.example.com');
                $this->fail('An invalid name was accepted.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('invalid_name', $exception->reason);
            }
        }

        $connection = $this->connectionIn(ConnectionStatus::Active);

        foreach ([fn () => $this->service->pause($connection->id, 'bogus'), fn () => $this->service->revoke($connection->id, 'bogus')] as $call) {
            try {
                $call();
                $this->fail('An invalid reason was accepted.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('invalid_reason', $exception->reason);
            }
        }
    }

    public function test_an_unknown_connector_is_refused(): void
    {
        $this->expectException(InvalidChannelOperation::class);
        $this->service->create('nonexistent', 'Shop', 'https://shop.example.com');
    }

    /**
     * @return array<string, array{ConnectorFailureReason, string}>
     */
    public static function failures(): array
    {
        return [
            'unauthorized' => [ConnectorFailureReason::Unauthorized, 'store_unauthorized'],
            'forbidden' => [ConnectorFailureReason::Forbidden, 'store_unauthorized'],
            'blocked' => [ConnectorFailureReason::BlockedAddress, 'blocked_address'],
            'version' => [ConnectorFailureReason::UnsupportedVersion, 'unsupported_version'],
            'tls' => [ConnectorFailureReason::TlsError, 'tls_error'],
            'rate limit' => [ConnectorFailureReason::RateLimited, 'store_rate_limited'],
            'not found' => [ConnectorFailureReason::NotFound, 'store_unreachable'],
            'unavailable' => [ConnectorFailureReason::Unavailable, 'store_unreachable'],
            'timeout' => [ConnectorFailureReason::Timeout, 'store_unreachable'],
            'invalid response' => [ConnectorFailureReason::InvalidResponse, 'store_unreachable'],
        ];
    }

    #[DataProvider('failures')]
    public function test_connector_failures_become_domain_errors(ConnectorFailureReason $reason, string $expected): void
    {
        $this->prepareFailing($reason);
        $connection = $this->connectionIn(ConnectionStatus::Paired);

        try {
            $this->service->verify($connection->id);
            $this->fail('The failure was swallowed.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame($expected, $exception->reason);
        }

        $this->assertSame(ConnectionStatus::Paired, $connection->fresh()->status);
        $this->assertNull($connection->fresh()->last_verified_at);
        $this->assertSame(1, $connection->fresh()->failure_count);
    }

    public function test_a_refused_key_on_an_active_connection_marks_it_auth_failed(): void
    {
        $this->prepareFailing(ConnectorFailureReason::Unauthorized);
        $connection = $this->connectionIn(ConnectionStatus::Active);
        Event::fake([ConnectionChanged::class]);

        try {
            $this->service->verify($connection->id);
        } catch (InvalidChannelOperation) {
        }

        $this->assertSame(ConnectionStatus::AuthFailed, $connection->fresh()->status);
        Event::assertDispatched(ConnectionChanged::class, fn (ConnectionChanged $event): bool => $event->action === 'auth_failed');
    }

    public function test_a_degraded_connection_recovers_after_a_good_verification(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Degraded);
        DB::table('channels_connections')->where('id', $connection->id)->update(['failure_count' => 4]);

        $recovered = $this->service->verify($connection->id);

        $this->assertSame(ConnectionStatus::Active, $recovered->status);
        $this->assertSame(0, $recovered->failureCount);
    }

    public function test_tenant_a_cannot_reach_the_connection_of_tenant_b_through_the_service(): void
    {
        $this->connectionIn(ConnectionStatus::Active, 'Own');
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);
        $foreign = $this->connectionIn(ConnectionStatus::Active, 'Foreign');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Owner));

        $this->assertSame(['Own'], array_map(static fn (ConnectionDetail $c): string => $c->name, $this->service->all()));

        foreach ([
            fn () => $this->service->get($foreign->id),
            fn () => $this->service->pair($foreign->id, $this->credentials()),
            fn () => $this->service->verify($foreign->id),
            fn () => $this->service->confirm($foreign->id),
            fn () => $this->service->pause($foreign->id, 'manual'),
            fn () => $this->service->resume($foreign->id),
            fn () => $this->service->revoke($foreign->id, 'other'),
        ] as $call) {
            try {
                $call();
                $this->fail('The foreign connection was reachable.');
            } catch (InvalidChannelOperation $exception) {
                $this->assertSame('connection_not_found', $exception->reason);
            }
        }

        $this->assertSame(ConnectionStatus::Active, Connection::query()->withoutGlobalScopes()->find($foreign->id)->status);
        $this->assertSame(0, $this->connector->calls('verify'));
    }

    public function test_the_directory_lists_only_the_own_connections(): void
    {
        $this->connectionIn(ConnectionStatus::Active, 'Own');
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);
        $foreign = $this->connectionIn(ConnectionStatus::Active, 'Foreign');

        $directory = $this->app->make(ConnectionDirectory::class);

        $this->assertSame(['Foreign'], array_map(fn ($summary): string => $summary->name, $directory->all()));
        $this->assertNull($directory->find($foreign->id + 1000));
    }

    public function test_the_service_refuses_without_the_flag(): void
    {
        $this->disableFeature('channels.connections');

        try {
            $this->service->all();
            $this->fail('The flag was not checked.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }
    }

    public function test_the_service_refuses_without_the_module_in_the_plan(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($tenantId);
        $this->actingAs($owner);

        try {
            $this->service->all();
            $this->fail('The module entitlement was not checked.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('module_not_entitled', $exception->reason);
        }
    }

    public function test_the_service_refuses_without_the_permission(): void
    {
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier);

        $this->expectException(AuthorizationException::class);
        $this->service->all();
    }

    public function test_a_manager_may_view_but_not_manage(): void
    {
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $this->actingAs($manager);

        $this->assertCount(0, $this->service->all());

        $this->expectException(AuthorizationException::class);
        $this->service->create('fake', 'Shop', 'https://shop.example.com');
    }

    public function test_the_purger_empties_every_channels_table_of_one_tenant_only(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);
        DB::table('channels_connection_locations')->insert(['tenant_id' => $this->tenantId, 'connection_id' => $connection->id, 'location_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('channels_pairings')->insert([
            'tenant_id' => $this->tenantId, 'connection_id' => $connection->id, 'code_hash' => hash('sha256', 'a'), 'method' => 'code',
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);
        $this->connectionIn(ConnectionStatus::Active, 'Other');

        $removed = $this->app->make(ChannelsDataPurger::class)->purge($this->tenantId);

        $this->assertSame(3, $removed);

        foreach (['channels_connections', 'channels_connection_locations', 'channels_pairings'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $this->tenantId)->count(), $table);
        }

        $this->assertSame(1, DB::table('channels_connections')->where('tenant_id', $otherTenant)->count());
    }

    private function prepareFailing(ConnectorFailureReason $reason): void
    {
        $failing = new FakeConnector((new StoreScenario)->withFailure($reason));
        $this->app->forgetInstance(Connections::class);
        $this->app->singleton(ConnectorRegistry::class, function () use ($failing): InMemoryConnectorRegistry {
            $fresh = new InMemoryConnectorRegistry;
            $fresh->register('fake', $failing);

            return $fresh;
        });
        $this->connector = $failing;
        $this->service = $this->app->make(Connections::class);
    }

    public function test_the_service_hands_out_no_model_and_no_credentials(): void
    {
        $reflection = new ReflectionClass(Connections::class);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()) {
                continue;
            }

            $returnType = (string) $method->getReturnType();
            $this->assertStringNotContainsString('Connection', str_replace(['ConnectionDetail'], '', $returnType), $method->getName());
            $this->assertContains($returnType, [ConnectionDetail::class, 'array'], $method->getName());
        }

        $connection = $this->connectionIn(ConnectionStatus::Active);
        $results = [$this->service->get($connection->id), $this->service->all(), $this->service->verify($connection->id)];
        $dump = json_encode($results, JSON_THROW_ON_ERROR).var_export($results, true).serialize($results);

        $this->assertStringNotContainsString('key-canary-1234', $dump);
        $this->assertStringNotContainsString('secret-canary-5678', $dump);
    }

    public function test_the_connector_receives_the_validated_target_resolved_once(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Paired);
        $captured = [];
        $factory = new Factory;
        $resolver = $this->resolver;

        $this->connector->onVerify = function (ConnectionAccess $access) use (&$captured, $factory, $resolver): void {
            $lookups = $resolver->lookups;
            $resolver->hosts['shop.example.com'] = ['10.0.0.5'];
            $factory->fake(function ($request, array $options) use (&$captured) {
                $captured['options'] = $options;
                $captured['url'] = $request->url();

                return Factory::response(['ok' => true]);
            });
            $access->http($factory)->get('probe');
            $captured['lookups'] = $resolver->lookups - $lookups;
        };

        $this->service->verify($connection->id);

        $this->assertSame(['shop.example.com:443:93.184.216.34'], $captured['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertFalse($captured['options']['allow_redirects']);
        $this->assertTrue($captured['options']['verify']);
        $this->assertSame('https://shop.example.com/probe', $captured['url']);
        $this->assertSame(0, $captured['lookups']);
    }

    public function test_the_access_exposes_no_raw_url_and_requires_a_validated_target(): void
    {
        $reflection = new ReflectionClass(ConnectionAccess::class);

        $this->assertSame([], $reflection->getProperties(ReflectionProperty::IS_PUBLIC));
        $this->assertSame(OutboundTarget::class, (string) $reflection->getConstructor()->getParameters()[0]->getType());

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $this->assertNotContains($method->getName(), ['baseUrl', 'url', 'target']);
        }
    }
}
