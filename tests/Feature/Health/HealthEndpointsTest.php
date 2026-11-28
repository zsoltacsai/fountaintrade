<?php

declare(strict_types=1);

namespace Tests\Feature\Health;

use App\Health\HealthCheck;
use App\Health\ReadinessProbe;
use App\Http\Middleware\RestrictToInternalNetwork;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class HealthEndpointsTest extends TestCase
{
    private const string PUBLIC_IP = '203.0.113.10';

    private const string DOCKER_PROXY_IP = '172.18.0.5';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false, 'health.token' => 'health-token-for-tests']);

        $this->bindProbe(['database' => true, 'redis' => true, 'storage' => true, 'migrations' => true, 'queue' => true]);
    }

    public function test_live_answers_from_the_internal_network(): void
    {
        $this->getJson('/health/live')
            ->assertOk()
            ->assertExactJson(['status' => 'ok'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_ready_reports_every_check_when_all_pass(): void
    {
        $this->getJson('/health/ready')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'checks' => ['database' => 'ok', 'redis' => 'ok', 'storage' => 'ok', 'migrations' => 'ok', 'queue' => 'ok'],
            ]);
    }

    public function test_ready_fails_with_503_and_leaks_no_internal_detail(): void
    {
        Log::spy();

        $this->app->bind(ReadinessProbe::class, fn (): ReadinessProbe => new ReadinessProbe([
            $this->check('database', true),
            new class implements HealthCheck
            {
                public function name(): string
                {
                    return 'redis';
                }

                public function check(): bool
                {
                    throw new RuntimeException('Connection refused to redis.internal:6379 with password s3cr3t-value');
                }
            },
        ]));

        $response = $this->getJson('/health/ready');

        $response->assertStatus(503)
            ->assertExactJson(['status' => 'fail', 'checks' => ['database' => 'ok', 'redis' => 'fail']]);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('redis.internal', $body);
        $this->assertStringNotContainsString('s3cr3t-value', $body);
        $this->assertStringNotContainsString('RuntimeException', $body);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context === ['check' => 'redis', 'exception_class' => RuntimeException::class],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endpoints(): iterable
    {
        yield 'live' => ['/health/live'];
        yield 'ready' => ['/health/ready'];
    }

    #[DataProvider('endpoints')]
    public function test_public_clients_get_not_found(string $endpoint): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP])
            ->getJson($endpoint)
            ->assertNotFound()
            ->assertJsonMissingPath('status');
    }

    #[DataProvider('endpoints')]
    public function test_public_clients_behind_the_edge_proxy_get_not_found(string $endpoint): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::DOCKER_PROXY_IP])
            ->withHeader('X-Forwarded-For', self::PUBLIC_IP)
            ->getJson($endpoint)
            ->assertNotFound();
    }

    public function test_a_forged_forwarded_header_from_a_public_client_is_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP])
            ->withHeader('X-Forwarded-For', '127.0.0.1')
            ->getJson('/health/ready')
            ->assertNotFound();
    }

    public function test_internal_requests_through_the_proxy_are_allowed(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::DOCKER_PROXY_IP])
            ->withHeader('X-Forwarded-For', '127.0.0.1')
            ->getJson('/health/ready')
            ->assertOk();
    }

    public function test_the_token_opens_the_endpoints_from_anywhere(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP])
            ->withHeader(RestrictToInternalNetwork::TOKEN_HEADER, 'health-token-for-tests')
            ->getJson('/health/ready')
            ->assertOk();
    }

    public function test_a_wrong_or_unconfigured_token_does_not_open_the_endpoints(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP])
            ->withHeader(RestrictToInternalNetwork::TOKEN_HEADER, 'wrong-token')
            ->getJson('/health/ready')
            ->assertNotFound();

        config(['health.token' => null]);

        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP])
            ->withHeader(RestrictToInternalNetwork::TOKEN_HEADER, '')
            ->getJson('/health/ready')
            ->assertNotFound();
    }

    public function test_the_endpoints_start_no_session(): void
    {
        $this->getJson('/health/live')->assertOk()->assertCookieMissing((string) config('session.cookie'));
        $this->getJson('/health/ready')->assertOk()->assertCookieMissing((string) config('session.cookie'));
    }

    /**
     * @param  array<string, bool>  $results
     */
    private function bindProbe(array $results): void
    {
        $checks = [];

        foreach ($results as $name => $result) {
            $checks[] = $this->check($name, $result);
        }

        $this->app->bind(ReadinessProbe::class, fn (): ReadinessProbe => new ReadinessProbe($checks));
    }

    private function check(string $name, bool $result): HealthCheck
    {
        return new readonly class($name, $result) implements HealthCheck
        {
            public function __construct(private string $checkName, private bool $result) {}

            public function name(): string
            {
                return $this->checkName;
            }

            public function check(): bool
            {
                return $this->result;
            }
        };
    }
}
