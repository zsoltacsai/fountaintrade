<?php

declare(strict_types=1);

namespace Tests\Feature\Queue;

use App\Queue\QueuedJobTimeouts;
use FilesystemIterator;
use FountainTrade\Core\Jobs\BuildTenantExport;
use FountainTrade\Import\Jobs\ProcessImportRun;
use FountainTrade\Pos\Receipts\ReceiptMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;
use Throwable;

final class QueuedJobTimeoutsTest extends TestCase
{
    public function test_the_redis_retry_after_is_above_the_timeout_of_every_queued_job(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');
        $jobs = $this->timeouts()->all();

        $this->assertNotSame([], $jobs);

        foreach ($jobs as $class => $timeout) {
            $this->assertLessThan($retryAfter, $timeout, "{$class} runs up to {$timeout} s but the redis queue re-delivers a reserved job after {$retryAfter} s.");
        }
    }

    public function test_the_retry_after_is_above_the_worker_default_timeout(): void
    {
        $this->assertLessThan((int) config('queue.connections.redis.retry_after'), (int) config('queues.worker_timeout'));
    }

    public function test_the_known_long_jobs_are_listed_with_their_own_timeouts(): void
    {
        $jobs = $this->timeouts()->all();

        $this->assertSame(3600, $jobs[ProcessImportRun::class]);
        $this->assertSame(900, $jobs[BuildTenantExport::class]);
    }

    public function test_a_job_without_a_timeout_runs_under_the_worker_default(): void
    {
        $jobs = (new QueuedJobTimeouts([ReceiptMail::class], 45))->all();

        $this->assertSame([ReceiptMail::class => 45], $jobs);
    }

    public function test_the_job_list_in_the_queue_configuration_is_complete(): void
    {
        $this->assertSame($this->discoveredQueuedClasses(), $this->listedQueuedClasses());
    }

    private function timeouts(): QueuedJobTimeouts
    {
        return new QueuedJobTimeouts($this->listedQueuedClasses(), (int) config('queues.worker_timeout'));
    }

    /**
     * @return list<class-string>
     */
    private function listedQueuedClasses(): array
    {
        $classes = array_values(array_unique((array) config('queues.jobs')));
        sort($classes);

        return $classes;
    }

    /**
     * @return list<class-string>
     */
    private function discoveredQueuedClasses(): array
    {
        $roots = ['App\\' => base_path('app')];

        foreach (glob(base_path('modules/*/composer.json')) ?: [] as $manifest) {
            $mappings = json_decode((string) file_get_contents($manifest), true)['autoload']['psr-4'] ?? [];

            foreach ($mappings as $namespace => $path) {
                $roots[$namespace] = dirname($manifest).'/'.trim($path, '/');
            }
        }

        $classes = [];

        foreach ($roots as $namespace => $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! str_contains((string) file_get_contents($file->getPathname()), 'ShouldQueue')) {
                    continue;
                }

                $class = $namespace.str_replace('/', '\\', substr($file->getPathname(), strlen($directory) + 1, -4));

                try {
                    if (class_exists($class) && is_subclass_of($class, ShouldQueue::class)) {
                        $classes[] = $class;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        sort($classes);

        return array_values(array_unique($classes));
    }
}
