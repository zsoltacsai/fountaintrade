<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Models\User;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ConnectionsHttpTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareConnections();
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
    }

    public function test_an_owner_creates_pairs_verifies_and_confirms_a_connection(): void
    {
        $this->confirmedPassword();

        $created = $this->actingAs($this->owner)
            ->postJson(route('channels.connections.store'), ['connector' => 'fake', 'name' => 'Main shop', 'base_url' => 'https://shop.example.com'])
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('connection.status', 'pending');
        $id = $created->json('connection.id');

        $this->actingAs($this->owner)
            ->postJson(route('channels.connections.pair', $id), ['credentials' => $this->credentials()])
            ->assertOk()
            ->assertJsonPath('connection.status', 'paired')
            ->assertJsonPath('connection.fingerprint', '…1234');

        $this->actingAs($this->owner)->postJson(route('channels.connections.confirm', $id))
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'verification_required');

        $this->actingAs($this->owner)->postJson(route('channels.connections.verify', $id))->assertOk();

        $this->actingAs($this->owner)->postJson(route('channels.connections.confirm', $id))
            ->assertOk()
            ->assertJsonPath('connection.status', 'active')
            ->assertJsonPath('connection.store_name', 'Fake store');
    }

    public function test_no_response_prop_audit_entry_or_log_ever_contains_a_secret(): void
    {
        $this->confirmedPassword();
        $connection = $this->connectionIn(ConnectionStatus::Pending);
        $logged = [];
        Log::listen(function ($message) use (&$logged): void {
            $logged[] = json_encode([$message->message, $message->context]);
        });

        $responses = [
            $this->actingAs($this->owner)->postJson(route('channels.connections.pair', $connection->id), ['credentials' => $this->credentials()])->getContent(),
            $this->actingAs($this->owner)->postJson(route('channels.connections.verify', $connection->id))->getContent(),
            $this->actingAs($this->owner)->getJson(route('channels.connections.show', $connection->id))->getContent(),
            $this->actingAs($this->owner)->getJson(route('channels.connections.index'))->getContent(),
            $this->actingAs($this->owner)->get(route('channels.connections.show', $connection->id), ['X-Inertia' => 'true', 'X-Inertia-Version' => ''])->getContent(),
            $this->actingAs($this->owner)->get(route('channels.connections.show', $connection->id))->getContent(),
            $this->actingAs($this->owner)->get(route('channels.index'))->getContent(),
            $this->actingAs($this->owner)->postJson(route('channels.connections.pair', $connection->id), ['credentials' => ['api_key' => 'key-canary-1234']])->getContent(),
        ];
        $this->actingAs($this->owner)->postJson(route('channels.connections.revoke', $connection->id), ['reason' => 'other']);

        $audit = json_encode(DB::table('core_audit_logs')->get()->all());
        $this->assertNotSame('[]', $audit);

        foreach ([...$responses, $audit, ...$logged] as $haystack) {
            $this->assertStringNotContainsString('key-canary-1234', (string) $haystack);
            $this->assertStringNotContainsString('secret-canary-5678', (string) $haystack);
        }

        $stored = DB::table('channels_connections')->get()->all();
        $this->assertStringNotContainsString('canary', (string) json_encode($stored));
    }

    public function test_the_pages_render_with_the_expected_props(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);

        $this->actingAs($this->owner)->get(route('channels.connections.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('channels/connections/Index')->has('connections', 1)->where('can_manage', true));

        $this->actingAs($this->owner)->get(route('channels.connections.show', $connection->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('channels/connections/Show')
                ->where('connection.fingerprint', '…1234')
                ->where('credential_fields', ['api_key', 'api_secret'])
                ->missing('connection.credentials'));

        $this->actingAs($this->owner)->get(route('channels.connections.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('channels/connections/Create')->where('connectors', static fn ($connectors): bool => in_array('fake', array_column(is_array($connectors) ? $connectors : $connectors->toArray(), 'key'), true)));

        $this->actingAs($this->owner)->get(route('channels.index'))
            ->assertInertia(fn (Assert $page) => $page->component('channels/Index')->has('connections', 1));
    }

    public function test_the_manage_actions_need_a_recent_password_confirmation(): void
    {
        $pending = $this->connectionIn(ConnectionStatus::Pending);
        $paired = $this->connectionIn(ConnectionStatus::Paired, 'Second');

        $this->actingAs($this->owner)->postJson(route('channels.connections.store'), ['connector' => 'fake', 'name' => 'X', 'base_url' => 'https://shop.example.com'])->assertStatus(423);
        $this->actingAs($this->owner)->postJson(route('channels.connections.pair', $pending->id), ['credentials' => $this->credentials()])->assertStatus(423);
        $this->actingAs($this->owner)->postJson(route('channels.connections.confirm', $paired->id))->assertStatus(423);
        $this->actingAs($this->owner)->postJson(route('channels.connections.revoke', $paired->id), ['reason' => 'other'])->assertStatus(423);

        $this->assertSame(ConnectionStatus::Pending, $pending->fresh()->status);
        $this->assertSame(ConnectionStatus::Paired, $paired->fresh()->status);
        $this->assertSame(2, Connection::query()->count());
    }

    public function test_an_owner_without_two_factor_is_sent_to_the_security_page(): void
    {
        $this->confirmedPassword();
        $owner = $this->addMember($this->tenantId, SystemRole::Owner);
        DB::table('users')->where('id', $owner->id)->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);

        $this->actingAs($owner->fresh())->get(route('channels.connections.index'))->assertRedirect();
    }

    public function test_non_manager_roles_are_refused(): void
    {
        $this->confirmedPassword();
        $connection = $this->connectionIn(ConnectionStatus::Active);
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($manager)->getJson(route('channels.connections.index'))->assertOk()->assertJsonPath('can_manage', false);
        $this->actingAs($manager)->getJson(route('channels.connections.create'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('channels.connections.revoke', $connection->id), ['reason' => 'other'])->assertForbidden();
        $this->actingAs($cashier)->getJson(route('channels.connections.index'))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('channels.connections.show', $connection->id))->assertForbidden();

        $this->assertSame(ConnectionStatus::Active, $connection->fresh()->status);
    }

    public function test_pause_and_resume_work_for_the_owner(): void
    {
        $connection = $this->connectionIn(ConnectionStatus::Active);

        $this->actingAs($this->owner)->postJson(route('channels.connections.pause', $connection->id), ['reason' => 'maintenance'])
            ->assertOk()->assertJsonPath('connection.status', 'paused')->assertJsonPath('connection.paused_reason', 'maintenance');
        $this->actingAs($this->owner)->postJson(route('channels.connections.resume', $connection->id))
            ->assertOk()->assertJsonPath('connection.status', 'active');
        $this->actingAs($this->owner)->postJson(route('channels.connections.pause', $connection->id), ['reason' => 'nope'])->assertUnprocessable();
    }

    public function test_a_blocked_address_gets_one_message_whatever_the_reason(): void
    {
        $this->confirmedPassword();
        $this->resolver->hosts['evil.example.com'] = ['10.0.0.1'];
        $messages = [];

        foreach (['http://shop.example.com', 'https://evil.example.com', 'https://127.0.0.1', 'https://shop.example.com:8443', 'https://nowhere.example.com'] as $url) {
            $response = $this->actingAs($this->owner)
                ->postJson(route('channels.connections.store'), ['connector' => 'fake', 'name' => 'X', 'base_url' => $url])
                ->assertUnprocessable()
                ->assertJsonPath('reason', 'blocked_address');
            $messages[] = $response->json('message');
        }

        $this->assertCount(1, array_unique($messages));
        $this->assertSame(0, Connection::query()->count());
        $this->assertSame(0, $this->connector->calls('verify'));
    }

    public function test_the_connection_limit_is_a_422(): void
    {
        $this->confirmedPassword();
        $this->connectionIn(ConnectionStatus::Active);

        $this->actingAs($this->owner)
            ->postJson(route('channels.connections.store'), ['connector' => 'fake', 'name' => 'Two', 'base_url' => 'https://other.example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'limit_exceeded');
    }

    public function test_another_tenants_connection_is_not_found_over_http(): void
    {
        $this->confirmedPassword();
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);
        $foreign = $this->connectionIn(ConnectionStatus::Active, 'Foreign');
        $this->actAsTenant($this->tenantId);
        $this->confirmedPassword();

        $this->actingAs($this->owner)->getJson(route('channels.connections.show', $foreign->id))->assertNotFound();
        $this->actingAs($this->owner)->postJson(route('channels.connections.revoke', $foreign->id), ['reason' => 'other'])->assertNotFound();
        $this->actingAs($this->owner)->postJson(route('channels.connections.verify', $foreign->id))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('channels.connections.index'))->assertOk()->assertJsonCount(0, 'connections');
        $this->assertSame(ConnectionStatus::Active, Connection::query()->withoutGlobalScopes()->find($foreign->id)->status);
    }

    public function test_the_routes_are_not_found_while_the_flag_is_off(): void
    {
        $this->disableFeature('channels.connections');

        $this->actingAs($this->owner)->getJson(route('channels.connections.index'))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('channels.connections.create'))->assertNotFound();
    }

    public function test_the_store_rejects_an_invalid_payload(): void
    {
        $this->confirmedPassword();

        $this->actingAs($this->owner)->postJson(route('channels.connections.store'), [])->assertUnprocessable()->assertJsonValidationErrors(['connector', 'name', 'base_url']);
    }

    private function confirmedPassword(): void
    {
        $this->withSession(['auth.password_confirmed_at' => time()]);
    }
}
