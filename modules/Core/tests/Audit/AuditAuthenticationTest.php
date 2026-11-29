<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

final class AuditAuthenticationTest extends TestCase
{
    use InteractsWithAuditLog;
    use RefreshDatabase;

    public function test_a_successful_login_is_recorded_with_the_actor_and_the_request_metadata(): void
    {
        $user = User::factory()->create();

        $this->withHeader('User-Agent', 'FountainTrade test agent')
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $row = $this->auditRow('auth.login');

        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame('user', $row['actor_type']);
        $this->assertSame('127.0.0.1', $row['ip']);
        $this->assertSame('FountainTrade test agent', $row['user_agent']);
        $this->assertSame('user', $row['subject_type']);
        $this->assertSame((string) $user->id, $row['subject_id']);

        $context = $this->auditContext($row);
        $this->assertSame('web', $context['guard']);
        $this->assertFalse($context['remember']);
    }

    public function test_a_logout_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect();

        $row = $this->auditRow('auth.logout');

        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame('web', $this->auditContext($row)['guard']);
    }

    public function test_a_failed_login_records_only_a_hash_of_the_email_address(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

        $row = $this->auditRow('auth.failed');
        $context = $this->auditContext($row);

        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame('web', $context['guard']);
        $this->assertArrayHasKey('email_hash', $context);
        $this->assertSame(hash('sha256', $user->email), $context['email_hash']);
        $this->assertStringNotContainsString($user->email, (string) $row['context']);
        $this->assertStringNotContainsString('wrong-password', (string) $row['context']);
    }

    public function test_a_failed_two_factor_challenge_is_recorded(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        TwoFactorAuthenticationFailed::dispatch($user);

        $row = $this->auditRow('auth.two_factor.failed');

        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame((string) $user->id, $row['subject_id']);
    }

    /**
     * @return iterable<string, array{0: \Closure(AuditLog): AuditLog}>
     */
    public static function failingAuditLogs(): iterable
    {
        yield 'throwing implementation' => [static fn (AuditLog $audit): AuditLog => new class implements AuditLog
        {
            public function record(AuditEntry $entry): void
            {
                throw new RuntimeException('audit backend is down');
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return [];
            }
        }];
    }

    /**
     * @param  \Closure(AuditLog): AuditLog  $factory
     */
    #[DataProvider('failingAuditLogs')]
    public function test_an_audit_failure_does_not_break_the_login_request(\Closure $factory): void
    {
        $log = Log::spy();

        $user = User::factory()->create();
        $this->app->instance(AuditLog::class, $factory($this->app->make(AuditLog::class)));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNoAuditRow('auth.login');
        $log->shouldHaveReceived('error')->atLeast()->once();
    }

    public function test_the_audit_logger_never_throws_on_an_unencodable_context(): void
    {
        $log = Log::spy();

        $audit = $this->app->make(AuditLog::class);

        try {
            $audit->record(new AuditEntry('test.unencodable', tenantId: 1, context: ['value' => INF]));
        } catch (Throwable $exception) {
            $this->fail('The audit logger threw: '.$exception::class);
        }

        $this->assertNoAuditRow('test.unencodable');
        $log->shouldHaveReceived('error')->withArgs(static fn (string $message): bool => $message === 'audit.record_failed')->atLeast()->once();
    }
}
