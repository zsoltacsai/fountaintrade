<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Console\Commands\QueueIdle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class QueueIdleCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database', 'health.critical_queues' => ['critical']]);
    }

    public function test_it_is_idle_without_running_critical_jobs(): void
    {
        $this->addJob('critical', reserved: false);
        $this->addJob('default', reserved: true);

        $this->artisan('ft:queue:idle')
            ->expectsOutput('critical 0')
            ->assertSuccessful();
    }

    public function test_it_is_busy_while_a_critical_job_runs(): void
    {
        $this->addJob('critical', reserved: true);

        $this->artisan('ft:queue:idle')
            ->expectsOutput('critical 1')
            ->assertExitCode(QueueIdle::BUSY);
    }

    public function test_the_queues_can_be_given_explicitly(): void
    {
        $this->addJob('invoices', reserved: true);

        $this->artisan('ft:queue:idle', ['--queue' => ['critical', 'invoices']])
            ->expectsOutput('critical 0')
            ->expectsOutput('invoices 1')
            ->assertExitCode(QueueIdle::BUSY);
    }

    private function addJob(string $queue, bool $reserved): void
    {
        DB::table('jobs')->insert([
            'queue' => $queue,
            'payload' => '{}',
            'attempts' => $reserved ? 1 : 0,
            'reserved_at' => $reserved ? time() : null,
            'available_at' => time(),
            'created_at' => time(),
        ]);
    }
}
