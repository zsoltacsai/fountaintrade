<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Services\PairingLinks;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PairingLinkTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'https://app.example.com');
        $this->prepareConnections();
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->connectionId = $this->connectionIn(ConnectionStatus::Pending)->id;
        RateLimiter::clear('channels-pairing');
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function links(): PairingLinks
    {
        return $this->app->make(PairingLinks::class);
    }

    private function tokenOf(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $token = $query['user_id'] ?? '';

        return is_string($token) ? $token : '';
    }

    /**
     * @return array<string, string>
     */
    private function callbackBody(string $token): array
    {
        return ['user_id' => $token, 'api_key' => 'key-callback-1234', 'api_secret' => 'secret-callback-5678'];
    }

    private function issue(): string
    {
        return $this->tokenOf($this->links()->issue($this->connectionId)->url);
    }

    public function test_the_link_is_issued_for_ten_minutes_and_only_the_hash_of_the_code_is_stored(): void
    {
        $link = $this->links()->issue($this->connectionId);
        $token = $this->tokenOf($link->url);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $token);
        $this->assertStringContainsString('callback_url='.rawurlencode('https://app.example.com/api/channels/v1/pairing/authorize-callback'), $link->url);
        $this->assertEqualsWithDelta(600, now()->diffInSeconds($link->expiresAt), 3);
        $this->assertSame(1, DB::table('channels_pairings')->count());
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('channels_pairings')->get()));
        $this->assertStringNotContainsString($token, print_r($link, true));
    }

    public function test_a_valid_callback_pairs_the_connection_once_and_the_code_cannot_be_redeemed_again(): void
    {
        $token = $this->issue();

        $this->assertTrue($this->links()->redeem($token, $this->callbackBody($token)));

        $connection = Connection::query()->findOrFail($this->connectionId);
        $this->assertSame(ConnectionStatus::Paired, $connection->status);
        $this->assertSame(['api_key' => 'key-callback-1234', 'api_secret' => 'secret-callback-5678'], $connection->credentials);
        $this->assertNull($connection->last_verified_at);
        $this->assertFalse($this->links()->redeem($token, [...$this->callbackBody($token), 'api_key' => 'key-second-attempt-1']));
        $this->assertSame('key-callback-1234', Connection::query()->findOrFail($this->connectionId)->credentials['api_key'] ?? null);
    }

    public function test_an_expired_unknown_or_malformed_code_is_refused_without_a_change(): void
    {
        $token = $this->issue();
        $this->travel(11)->minutes();

        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $this->assertFalse($this->links()->redeem(str_repeat('a', 43), $this->callbackBody(str_repeat('a', 43))));
        $this->assertFalse($this->links()->redeem('short', $this->callbackBody('short')));
        $this->assertFalse($this->links()->redeem(null, []));
        $this->assertNull(Connection::query()->findOrFail($this->connectionId)->credentials);
        $this->assertSame(ConnectionStatus::Pending, Connection::query()->findOrFail($this->connectionId)->status);
    }

    public function test_a_new_link_invalidates_the_earlier_live_one(): void
    {
        $first = $this->issue();
        $second = $this->issue();

        $this->assertFalse($this->links()->redeem($first, $this->callbackBody($first)));
        $this->assertTrue($this->links()->redeem($second, $this->callbackBody($second)));
    }

    public function test_an_invalid_payload_does_not_consume_the_code_but_five_of_them_kill_it(): void
    {
        $token = $this->issue();

        $this->assertFalse($this->links()->redeem($token, ['user_id' => $token, 'api_key' => 'only-a-key']));
        $this->assertNull(DB::table('channels_pairings')->value('consumed_at'));
        $this->assertSame(1, (int) DB::table('channels_pairings')->value('failed_attempts'));

        for ($i = 0; $i < 4; $i++) {
            $this->links()->redeem($token, ['user_id' => $token]);
        }

        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $this->assertNull(Connection::query()->findOrFail($this->connectionId)->credentials);
    }

    public function test_a_revoked_connection_cannot_be_paired_by_a_live_code(): void
    {
        $token = $this->issue();
        Connection::query()->whereKey($this->connectionId)->update(['status' => ConnectionStatus::Revoked->value]);

        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $this->assertNull(Connection::query()->findOrFail($this->connectionId)->credentials);
        $this->assertNull(DB::table('channels_pairings')->value('consumed_at'));
    }

    public function test_a_code_of_one_tenant_never_touches_the_connection_of_another(): void
    {
        $token = $this->issue();
        [$otherTenantId, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);
        $this->actingAs($otherOwner);
        $otherConnection = $this->connectionIn(ConnectionStatus::Pending, 'Other shop');

        $this->assertTrue($this->links()->redeem($token, $this->callbackBody($token)));

        $this->assertNull(Connection::query()->withoutGlobalScopes()->findOrFail($otherConnection->id)->credentials);
        $this->assertSame(ConnectionStatus::Paired, Connection::query()->withoutGlobalScopes()->findOrFail($this->connectionId)->status);
    }

    public function test_the_link_cannot_be_issued_for_the_connection_of_another_tenant(): void
    {
        [$otherTenantId, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);
        $this->actingAs($otherOwner);
        $otherConnection = $this->connectionIn(ConnectionStatus::Pending, 'Other shop');

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->addMember($this->tenantId, SystemRole::Owner));

        try {
            $this->links()->issue($otherConnection->id);
            $this->fail('A link was issued for a foreign connection.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        $this->assertSame(0, DB::table('channels_pairings')->count());
    }

    public function test_a_code_whose_row_belongs_to_another_tenant_than_its_connection_is_refused(): void
    {
        $token = $this->issue();
        [$otherTenantId] = $this->tenantWithMember();
        Schema::disableForeignKeyConstraints();
        DB::table('channels_pairings')->update(['tenant_id' => $otherTenantId]);
        Schema::enableForeignKeyConstraints();

        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $this->assertNull(Connection::query()->withoutGlobalScopes()->findOrFail($this->connectionId)->credentials);
        $this->assertNull(DB::table('channels_pairings')->value('consumed_at'));
    }

    public function test_the_flag_the_entitlement_and_the_permission_are_enforced(): void
    {
        $token = $this->issue();

        $this->disableFeature('channels.connections');
        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $reason = null;

        try {
            $this->links()->issue($this->connectionId);
        } catch (InvalidChannelOperation $exception) {
            $reason = $exception->reason;
        }

        $this->assertSame('feature_disabled', $reason);
        $this->enableFeature('channels.connections');

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'channels');
        $this->assertFalse($this->links()->redeem($token, $this->callbackBody($token)));
        $this->app->make(Entitlements::class)->enableModuleForTenant($this->tenantId, 'channels');

        $this->actingAs($this->addMember($this->tenantId, SystemRole::Manager));
        $this->expectException(AuthorizationException::class);
        $this->links()->issue($this->connectionId);
    }

    public function test_the_link_needs_an_https_application_address(): void
    {
        config()->set('app.url', 'http://app.example.com');

        try {
            $this->links()->issue($this->connectionId);
            $this->fail('An insecure callback address was accepted.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('callback_not_https', $exception->reason);
        }

        $this->assertSame(0, DB::table('channels_pairings')->count());
    }

    public function test_the_callback_endpoint_answers_alike_for_every_refusal_and_never_echoes_the_secrets(): void
    {
        $token = $this->issue();

        $unknown = $this->postJson('/api/channels/v1/pairing/authorize-callback', $this->callbackBody(str_repeat('b', 43)));
        $malformed = $this->postJson('/api/channels/v1/pairing/authorize-callback', ['user_id' => 'x']);
        $ok = $this->postJson('/api/channels/v1/pairing/authorize-callback', $this->callbackBody($token));
        $again = $this->postJson('/api/channels/v1/pairing/authorize-callback', $this->callbackBody($token));

        $ok->assertOk();
        $this->assertStringNotContainsString('secret-callback-5678', $ok->getContent() ?: '');
        $unknown->assertNotFound();
        $malformed->assertNotFound();
        $again->assertNotFound();
        $this->assertSame($unknown->getContent(), $again->getContent());
        $this->assertSame($unknown->getContent(), $malformed->getContent());
        $this->assertSame(ConnectionStatus::Paired, Connection::query()->findOrFail($this->connectionId)->status);
    }

    public function test_the_callback_endpoint_is_throttled_and_refuses_an_oversized_body(): void
    {
        $this->call('POST', '/api/channels/v1/pairing/authorize-callback', [], [], [], ['CONTENT_TYPE' => 'application/json'], str_repeat('a', 5000))->assertStatus(413);

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/channels/v1/pairing/authorize-callback', ['user_id' => 'x'])->assertNotFound();
        }

        $this->postJson('/api/channels/v1/pairing/authorize-callback', ['user_id' => 'x'])->assertStatus(429);
    }

    public function test_the_issuing_endpoint_needs_the_password_confirmation_and_is_never_cached(): void
    {
        $this->postJson(route('channels.connections.pairing-link', $this->connectionId))->assertStatus(423);

        $response = $this->withSession(['auth.password_confirmed_at' => time()])->postJson(route('channels.connections.pairing-link', $this->connectionId));

        $response->assertOk()->assertJsonStructure(['authorize_url', 'expires_at']);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
