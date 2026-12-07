<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Queue;

use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Queue\TenantFairness;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class TenantFairnessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'queues.tenant_fairness.default' => ['concurrency' => 2, 'per_minute' => 5],
            'queues.tenant_fairness.queues' => ['channels' => ['concurrency' => 1, 'per_minute' => 100]],
            'queues.tenant_fairness.release_delay' => 15,
        ]);
    }

    public function test_the_queue_names_match_the_configuration(): void
    {
        $this->assertSame(config('queues.names'), QueueName::values());
    }

    public function test_a_job_without_a_tenant_is_not_limited(): void
    {
        $job = new FairnessProbeJob(null, 'channels');
        $middleware = new TenantFairness(concurrency: 1, perMinute: 1);

        for ($i = 0; $i < 3; $i++) {
            $middleware->handle($job, fn () => $job->runs++);
        }

        $this->assertSame(3, $job->runs);
        $this->assertSame([], $job->releases);
    }

    public function test_a_tenant_cannot_exceed_its_concurrency_on_a_queue(): void
    {
        $middleware = new TenantFairness;
        $outer = new FairnessProbeJob(7, 'channels');
        $inner = new FairnessProbeJob(7, 'channels');
        $other = new FairnessProbeJob(8, 'channels');

        $middleware->handle($outer, function () use ($middleware, $inner, $other): void {
            $middleware->handle($inner, fn () => $inner->runs++);
            $middleware->handle($other, fn () => $other->runs++);
        });

        $this->assertSame(0, $inner->runs);
        $this->assertSame([15], $inner->releases);
        $this->assertSame(1, $other->runs);
    }

    public function test_the_slot_is_freed_after_the_job_and_after_an_exception(): void
    {
        $middleware = new TenantFairness;
        $first = new FairnessProbeJob(7, 'channels');

        try {
            $middleware->handle($first, function (): void {
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }

        $second = new FairnessProbeJob(7, 'channels');
        $middleware->handle($second, fn () => $second->runs++);

        $this->assertSame(1, $second->runs);
        $this->assertSame([], $second->releases);
    }

    public function test_a_tenant_is_limited_per_minute_and_the_others_are_not(): void
    {
        $middleware = new TenantFairness(concurrency: 0);
        $noisy = new FairnessProbeJob(1, 'feeds');
        $quiet = new FairnessProbeJob(2, 'feeds');

        for ($i = 0; $i < 8; $i++) {
            $middleware->handle($noisy, fn () => $noisy->runs++);
        }
        $middleware->handle($quiet, fn () => $quiet->runs++);

        $this->assertSame(5, $noisy->runs);
        $this->assertCount(3, $noisy->releases);
        $this->assertGreaterThanOrEqual(15, min($noisy->releases));
        $this->assertSame(1, $quiet->runs);
    }

    public function test_the_limits_are_per_queue(): void
    {
        $middleware = new TenantFairness;
        $channels = new FairnessProbeJob(3, 'channels');
        $invoicing = new FairnessProbeJob(3, 'invoicing');

        $middleware->handle($channels, function () use ($middleware, $invoicing): void {
            $middleware->handle($invoicing, fn () => $invoicing->runs++);
        });

        $this->assertSame(1, $invoicing->runs);
    }
}

final class FairnessProbeJob implements TenantAware
{
    public int $runs = 0;

    /** @var list<int> */
    public array $releases = [];

    public ?object $job;

    public function __construct(private readonly int|string|null $tenant, string $queue)
    {
        $this->job = new class($queue)
        {
            public function __construct(private readonly string $queue) {}

            public function getQueue(): string
            {
                return $this->queue;
            }
        };
    }

    public function tenantId(): int|string|null
    {
        return $this->tenant;
    }

    public function release(int $delay = 0): void
    {
        $this->releases[] = $delay;
    }
}
