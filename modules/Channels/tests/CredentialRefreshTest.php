<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\RefreshesCredentials;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Services\ConnectorSessions;
use FountainTrade\Channels\Services\CredentialRefresher;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class CredentialRefreshTest extends TestCase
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
        [$this->tenantId] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->connectionId = $this->tokenConnection(CarbonImmutable::now()->subMinute())->id;
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function tokenConnection(CarbonImmutable $expiresAt, string $name = 'Token shop'): Connection
    {
        $connection = $this->connectionIn(ConnectionStatus::Active, $name);
        $connection->forceFill(['credentials' => $this->tokens('old', $expiresAt)])->save();

        return $connection;
    }

    /**
     * @return array<string, string>
     */
    private function tokens(string $label, CarbonImmutable $expiresAt): array
    {
        return [
            'access_token' => 'access-'.$label,
            'refresh_token' => 'refresh-'.$label,
            'access_expires_at' => (string) $expiresAt->getTimestamp(),
        ];
    }

    private function sessions(): ConnectorSessions
    {
        return $this->app->make(ConnectorSessions::class);
    }

    private function failureOf(callable $call): ConnectorFailure
    {
        try {
            $call();
        } catch (ConnectorFailure $failure) {
            return $failure;
        }

        $this->fail('The call did not fail.');
    }

    private function stored(int $id): Connection
    {
        return Connection::query()->withoutGlobalScopes()->findOrFail($id);
    }

    public function test_an_expired_access_token_is_replaced_before_the_session_opens(): void
    {
        $recordedAt = $this->stored($this->connectionId)->credentials_recorded_at;

        $session = $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $this->assertSame('access-1', $session->access->credential('access_token'));
        $this->assertSame(1, $this->connector->calls('refreshCredentials'));
        $this->assertSame('refresh-1', $this->stored($this->connectionId)->credentials['refresh_token'] ?? null);
        $this->assertSame($recordedAt?->getTimestamp(), $this->stored($this->connectionId)->credentials_recorded_at?->getTimestamp());
        $this->assertStringNotContainsString('access-1', (string) DB::table('channels_connections')->where('id', $this->connectionId)->value('credentials'));
    }

    public function test_a_token_that_lives_beyond_the_margin_is_left_alone(): void
    {
        $this->stored($this->connectionId)->forceFill(['credentials' => $this->tokens('live', CarbonImmutable::now()->addHours(2))])->save();

        $session = $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $this->assertSame('access-live', $session->access->credential('access_token'));
        $this->assertSame(0, $this->connector->calls('refreshCredentials'));
    }

    public function test_a_token_inside_the_margin_is_refreshed_once_and_not_again(): void
    {
        $this->stored($this->connectionId)->forceFill(['credentials' => $this->tokens('near', CarbonImmutable::now()->addSeconds(CredentialRefresher::MARGIN_SECONDS - 30))])->save();

        $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);
        $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $this->assertSame(1, $this->connector->calls('refreshCredentials'));
    }

    public function test_credentials_without_an_expiry_are_never_refreshed(): void
    {
        $plain = $this->connectionIn(ConnectionStatus::Active, 'Plain shop');

        $this->sessions()->open($plain->id, [ConnectionStatus::Active]);

        $this->assertSame(0, $this->connector->calls('refreshCredentials'));
        $this->assertSame($this->credentials(), $this->stored($plain->id)->credentials);
    }

    public function test_a_refresh_done_by_another_worker_meanwhile_is_not_repeated(): void
    {
        $checks = 0;
        $this->connector->onExpiryCheck = function () use (&$checks): void {
            $checks++;

            if ($checks === 1) {
                $this->stored($this->connectionId)->forceFill(['credentials' => $this->tokens('other-worker', CarbonImmutable::now()->addHours(12))])->save();
            }
        };

        $session = $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $this->assertSame(0, $this->connector->calls('refreshCredentials'));
        $this->assertSame('access-other-worker', $session->access->credential('access_token'));
    }

    public function test_a_lost_response_keeps_the_old_tokens_and_the_next_attempt_recovers(): void
    {
        $this->connector->onRefresh = static fn (): array => throw ConnectorFailure::of(ConnectorFailureReason::Timeout);

        try {
            $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);
            $this->fail('A lost refresh response did not surface.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Timeout, $failure->reason);
        }

        $this->assertSame('refresh-old', $this->stored($this->connectionId)->credentials['refresh_token'] ?? null);

        $this->connector->onRefresh = null;
        $session = $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $this->assertSame('access-2', $session->access->credential('access_token'));
        $this->assertSame('refresh-2', $this->stored($this->connectionId)->credentials['refresh_token'] ?? null);
    }

    public function test_a_rejected_refresh_token_surfaces_as_unauthorized_and_changes_nothing(): void
    {
        $this->connector->onRefresh = static fn (): array => throw ConnectorFailure::of(ConnectorFailureReason::Unauthorized);

        try {
            $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);
            $this->fail('A rejected refresh token was accepted.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Unauthorized, $failure->reason);
        }

        $this->assertSame('refresh-old', $this->stored($this->connectionId)->credentials['refresh_token'] ?? null);
        $this->assertSame('access-old', $this->stored($this->connectionId)->credentials['access_token'] ?? null);
    }

    public function test_an_empty_or_malformed_refresh_answer_is_not_stored(): void
    {
        foreach ([[], ['access_token' => 'access-new', 'refresh_token' => '']] as $answer) {
            $this->connector->onRefresh = static fn (): array => $answer;

            try {
                $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);
                $this->fail('A malformed refresh answer was stored.');
            } catch (ConnectorFailure $failure) {
                $this->assertSame(ConnectorFailureReason::InvalidResponse, $failure->reason);
            }

            $this->assertSame('access-old', $this->stored($this->connectionId)->credentials['access_token'] ?? null);
        }
    }

    public function test_the_connection_of_another_tenant_is_never_refreshed(): void
    {
        [$otherTenantId] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);
        $foreign = $this->tokenConnection(CarbonImmutable::now()->subMinute(), 'Foreign shop');

        $this->actAsTenant($this->tenantId);

        try {
            $this->app->make(CredentialRefresher::class)->refreshIfDue($foreign->id);
            $this->fail('A foreign connection was refreshed.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('connection_not_found', $exception->reason);
        }

        $this->assertSame(0, $this->connector->calls('refreshCredentials'));
        $this->assertSame('access-old', $this->stored($foreign->id)->credentials['access_token'] ?? null);
    }

    public function test_a_disabled_feature_blocks_the_refresh(): void
    {
        $this->disableFeature('channels.connections');

        try {
            $this->app->make(CredentialRefresher::class)->refreshIfDue($this->connectionId);
            $this->fail('The refresh ran with the feature off.');
        } catch (InvalidChannelOperation $exception) {
            $this->assertSame('feature_disabled', $exception->reason);
        }

        $this->assertSame(0, $this->connector->calls('refreshCredentials'));
    }

    public function test_inside_an_outer_transaction_every_read_of_the_connection_locks_first_and_nothing_refreshes_twice(): void
    {
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'channels_connections')) {
                $statements[] = strtolower($query->sql);
            }
        });

        DB::transaction(function (): void {
            $refresher = $this->app->make(CredentialRefresher::class);

            $this->assertTrue($refresher->refreshIfDue($this->connectionId));
            $this->assertFalse($refresher->refreshIfDue($this->connectionId));
        });

        $this->assertSame(1, $this->connector->calls('refreshCredentials'));
        $this->assertNotSame([], $statements);

        foreach ($statements as $sql) {
            $this->assertStringContainsString('for update', $sql);
        }
    }

    public function test_a_timed_out_provider_call_is_a_connector_failure_and_stores_nothing(): void
    {
        $this->connector->onRefresh = static fn (): array => throw ConnectorFailure::of(ConnectorFailureReason::Timeout);

        $failure = $this->failureOf(fn () => $this->app->make(CredentialRefresher::class)->refreshIfDue($this->connectionId));

        $this->assertSame(ConnectorFailureReason::Timeout, $failure->reason);
        $this->assertSame('access-old', $this->stored($this->connectionId)->credentials['access_token'] ?? null);
    }

    public function test_a_refresh_that_overruns_its_budget_is_logged_without_losing_the_new_tokens(): void
    {
        $log = Log::spy();
        $this->connector->onRefresh = function (): array {
            $this->travel(RefreshesCredentials::TIMEOUT_SECONDS + 5)->seconds();

            return $this->tokens('slow', CarbonImmutable::now()->addHours(12));
        };

        $this->app->make(CredentialRefresher::class)->refreshIfDue($this->connectionId);

        $log->shouldHaveReceived('warning')->with('channels.credentials.refresh_slow', ['connection_id' => $this->connectionId])->once();
        $this->assertSame('access-slow', $this->stored($this->connectionId)->credentials['access_token'] ?? null);
    }

    public function test_the_log_names_the_connection_but_never_a_token(): void
    {
        $log = Log::spy();

        $this->sessions()->open($this->connectionId, [ConnectionStatus::Active]);

        $log->shouldHaveReceived('info')->with('channels.credentials.refreshed', ['connection_id' => $this->connectionId])->once();
    }
}
