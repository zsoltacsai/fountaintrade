<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Health\ReadinessProbe;
use App\Monitoring\HostStatusReader;
use App\Monitoring\SchedulerHeartbeat;
use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use Illuminate\Contracts\Config\Repository;

final readonly class InfrastructureSection implements PreflightSection
{
    private const int HEARTBEAT_WARN_SECONDS = 180;

    private const int HEARTBEAT_FAIL_SECONDS = 600;

    private const array HOST_CHECKS = ['backup', 'binlog', 'certificate', 'agent', 'deploy'];

    public function __construct(
        private ReadinessProbe $probe,
        private SchedulerHeartbeat $heartbeat,
        private HostStatusReader $host,
        private Repository $config,
    ) {}

    public function name(): string
    {
        return 'infrastructure';
    }

    public function results(): array
    {
        $results = [];

        foreach ($this->probe->run() as $name => $passed) {
            $results[] = CheckResult::when($passed, 'readiness-'.$name, "Readiness check {$name} passes.", "Readiness check {$name} fails.");
        }

        $results[] = CheckResult::when(
            $this->config->get('filesystems.default') === 's3',
            'filesystem-default',
            'The default filesystem disk is s3.',
            'FILESYSTEM_DISK must be s3: files on a local disk are lost when the container is replaced.',
        );

        $results[] = CheckResult::when(
            ! in_array($this->config->get('queue.default'), ['sync', 'null', null], true),
            'queue-connection',
            'The queue connection is asynchronous.',
            'QUEUE_CONNECTION must not be sync or null.',
        );

        $results[] = $this->scheduler();

        return [...$results, ...$this->hostChecks()];
    }

    private function scheduler(): CheckResult
    {
        $age = $this->heartbeat->ageSeconds();

        if ($age === null) {
            return CheckResult::fail('scheduler', 'No scheduler heartbeat yet: the scheduler container is not running or has not completed a minute.');
        }

        if ($age >= self::HEARTBEAT_FAIL_SECONDS) {
            return CheckResult::fail('scheduler', "The scheduler heartbeat is {$age} seconds old.");
        }

        return $age >= self::HEARTBEAT_WARN_SECONDS
            ? CheckResult::warn('scheduler', "The scheduler heartbeat is {$age} seconds old.")
            : CheckResult::ok('scheduler', "The scheduler heartbeat is {$age} seconds old.");
    }

    /**
     * @return list<CheckResult>
     */
    private function hostChecks(): array
    {
        $status = $this->host->read();

        if (! $status['available']) {
            return [CheckResult::warn('host-monitor', 'The host monitor status is not published (ft-monitor is not running or the status directory is not mounted); backup, certificate and agent state cannot be confirmed.')];
        }

        $results = [CheckResult::when(
            ! $status['stale'],
            'host-monitor',
            'The host monitor status is fresh.',
            'The host monitor status is stale: ft-monitor stopped running.',
            CheckStatus::Fail,
        )];

        foreach (self::HOST_CHECKS as $name) {
            $check = $status['checks'][$name] ?? null;
            $id = 'host-'.$name;

            if ($check === null) {
                $results[] = CheckResult::warn($id, "The host monitor does not report the {$name} check.");

                continue;
            }

            $message = "Host monitor {$name}: {$check['status']}".($check['message'] === '' ? '.' : ' ('.$check['message'].').');

            $results[] = match ($check['status']) {
                'ok' => CheckResult::ok($id, $message),
                'crit' => CheckResult::fail($id, $message),
                default => CheckResult::warn($id, $message),
            };
        }

        return $results;
    }
}
