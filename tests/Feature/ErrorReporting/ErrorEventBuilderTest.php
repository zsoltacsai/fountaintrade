<?php

declare(strict_types=1);

namespace Tests\Feature\ErrorReporting;

use App\ErrorReporting\ErrorEventBuilder;
use App\Exceptions\ErrorReference;
use App\Logging\RedactSensitiveData;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use RuntimeException;
use Tests\TestCase;

final class ErrorEventBuilderTest extends TestCase
{
    public function test_the_request_is_described_by_its_route_pattern_only(): void
    {
        $request = Request::create('/pos/receipts/9876543/refund?email=a@b.example', 'POST', ['password' => 'p4ssw0rd-value', 'name' => 'Kovács János'], ['session' => 'cookie-value'], [], ['HTTP_AUTHORIZATION' => 'Bearer top-secret-token', 'REMOTE_ADDR' => '198.51.100.23']);
        $route = new Route('POST', '/pos/receipts/{receipt}/refund', fn () => null);
        $route->name('pos.refund');
        $route->bind($request);
        $request->setRouteResolver(fn (): Route => $route);

        $event = $this->builder()->build(new RuntimeException('failed'), $request);
        $payload = json_encode($event, JSON_THROW_ON_ERROR);

        $this->assertSame('POST', $event['request']['method']);
        $this->assertStringEndsWith('/pos/receipts/{receipt}/refund', $event['request']['url']);
        $this->assertSame('pos.refund', $event['tags']['route']);
        $this->assertSame(['method', 'url'], array_keys($event['request']));

        foreach (['9876543', 'a@b.example', 'p4ssw0rd-value', 'Kovács', 'cookie-value', 'top-secret-token', '198.51.100.23'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $payload);
        }

        $this->assertArrayNotHasKey('user', $event);
        $this->assertArrayNotHasKey('server_name', $event);
    }

    public function test_the_tenant_is_only_present_as_a_stable_hash(): void
    {
        $tenant = 'b6f1c0de-1111-2222-3333-444455556666';
        $builder = $this->builder($this->tenantContext($tenant));

        $first = $builder->build(new RuntimeException('x'), null);
        $second = $builder->build(new RuntimeException('y'), null);

        $this->assertSame($first['tags']['tenant'], $second['tags']['tenant']);
        $this->assertSame(16, strlen($first['tags']['tenant']));
        $this->assertStringNotContainsString($tenant, json_encode($first, JSON_THROW_ON_ERROR));

        $other = $this->builder($this->tenantContext('another-tenant'))->build(new RuntimeException('x'), null);
        $this->assertNotSame($first['tags']['tenant'], $other['tags']['tenant']);
    }

    public function test_without_a_tenant_there_is_no_tenant_tag(): void
    {
        $event = $this->builder()->build(new RuntimeException('x'), null);

        $this->assertArrayNotHasKey('tenant', $event['tags']);
    }

    public function test_the_message_is_scrubbed_and_truncated(): void
    {
        $message = 'user kovacs.janos@example.hu from 203.0.113.9 and 2001:db8::1 called +36 30 123 4567 password=hunter2hunter2 '.str_repeat('a', 3000);

        $value = $this->builder()->build(new RuntimeException($message), null)['exception']['values'][0]['value'];

        $this->assertStringNotContainsString('kovacs.janos', $value);
        $this->assertStringNotContainsString('203.0.113.9', $value);
        $this->assertStringNotContainsString('2001:db8', $value);
        $this->assertStringNotContainsString('123 4567', $value);
        $this->assertStringNotContainsString('hunter2hunter2', $value);
        $this->assertLessThanOrEqual(1000, mb_strlen($value));
    }

    public function test_the_stack_trace_has_relative_paths_and_no_arguments(): void
    {
        $exception = $this->thrownWithSecretArgument('arg-secret-value');

        $event = $this->builder()->build($exception, null);
        $frames = $event['exception']['values'][0]['stacktrace']['frames'];
        $payload = json_encode($event, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($frames);
        $this->assertStringNotContainsString('arg-secret-value', $payload);
        $this->assertStringNotContainsString(base_path().DIRECTORY_SEPARATOR, $payload);
        $this->assertStringNotContainsString(str_replace('\\', '/', base_path()).'/', str_replace('\\\\', '/', $payload));
        $this->assertArrayNotHasKey('vars', $frames[0]);
    }

    public function test_a_previous_exception_chain_is_reported_oldest_first(): void
    {
        $event = $this->builder()->build(new RuntimeException('outer', 0, new \LogicException('inner')), null);

        $types = array_column($event['exception']['values'], 'type');

        $this->assertSame([\LogicException::class, RuntimeException::class], $types);
    }

    public function test_the_fingerprint_depends_on_class_and_location_not_on_the_message(): void
    {
        $builder = $this->builder();
        $make = static fn (string $message): RuntimeException => new RuntimeException($message);

        $this->assertSame($builder->fingerprint($make('a')), $builder->fingerprint($make('b')));
        $this->assertNotSame($builder->fingerprint($make('a')), $builder->fingerprint(new RuntimeException('a')));
    }

    private function thrownWithSecretArgument(string $secret): RuntimeException
    {
        try {
            $this->throwing($secret);
        } catch (RuntimeException $exception) {
            return $exception;
        }

        throw new \LogicException('unreachable');
    }

    private function throwing(string $secret): never
    {
        throw new RuntimeException('failed');
    }

    private function builder(?TenantContext $tenants = null): ErrorEventBuilder
    {
        return new ErrorEventBuilder(
            RedactSensitiveData::redactor(),
            new ErrorReference,
            $tenants ?? $this->tenantContext(null),
            'testing',
            '1.0.0',
            'hash-key',
            1000,
            40,
            base_path(),
        );
    }

    private function tenantContext(?string $tenantId): TenantContext
    {
        return new class($tenantId) implements TenantContext
        {
            public function __construct(private readonly ?string $tenantId) {}

            public function currentTenantId(): ?string
            {
                return $this->tenantId;
            }

            public function exists(string $tenantId): bool
            {
                return true;
            }
        };
    }
}
