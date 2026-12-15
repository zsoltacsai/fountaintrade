<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Jobs;

use FountainTrade\Import\Jobs\ProcessImportRun;
use FountainTrade\Import\Support\ImportPhase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Tests\TestCase;

final class ProcessImportRunOverlapTest extends TestCase
{
    public function test_a_second_copy_of_the_same_run_is_dropped_while_the_first_is_running(): void
    {
        $first = new ProcessImportRun(7, 21, ImportPhase::Apply->value);
        $second = new ProcessImportRun(7, 21, ImportPhase::Apply->value);
        $secondRan = false;

        $this->through($first, function () use ($second, &$secondRan): void {
            $this->through($second, function () use (&$secondRan): void {
                $secondRan = true;
            });
        });

        $this->assertFalse($secondRan);
    }

    public function test_the_lock_is_free_again_after_the_first_copy_finished(): void
    {
        $ran = 0;

        $this->through(new ProcessImportRun(7, 21, ImportPhase::Apply->value), function () use (&$ran): void {
            $ran++;
        });
        $this->through(new ProcessImportRun(7, 21, ImportPhase::Apply->value), function () use (&$ran): void {
            $ran++;
        });

        $this->assertSame(2, $ran);
    }

    public function test_another_run_is_not_blocked(): void
    {
        $otherRan = false;

        $this->through(new ProcessImportRun(7, 21, ImportPhase::Apply->value), function () use (&$otherRan): void {
            $this->through(new ProcessImportRun(7, 22, ImportPhase::Apply->value), function () use (&$otherRan): void {
                $otherRan = true;
            });
        });

        $this->assertTrue($otherRan);
    }

    public function test_the_lock_expires_before_the_job_timeout_ends_so_a_killed_worker_does_not_block_the_redelivery(): void
    {
        $job = new ProcessImportRun(7, 21, ImportPhase::Apply->value);
        $middleware = $job->middleware()[0];

        $this->assertInstanceOf(WithoutOverlapping::class, $middleware);
        $this->assertSame($job->timeout, $middleware->expiresAfter);
        $this->assertLessThan((int) config('queue.connections.redis.retry_after'), $middleware->expiresAfter);
    }

    private function through(ProcessImportRun $job, callable $next): void
    {
        $middleware = $job->middleware()[0];
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware);
        $middleware->handle($job, static function () use ($next): void {
            $next();
        });
    }
}
