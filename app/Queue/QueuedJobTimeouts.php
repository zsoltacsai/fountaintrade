<?php

declare(strict_types=1);

namespace App\Queue;

use ReflectionClass;

final readonly class QueuedJobTimeouts
{
    /**
     * @param  list<class-string>  $jobs
     */
    public function __construct(
        private array $jobs,
        private int $workerTimeout,
    ) {}

    /**
     * @return array<class-string, int>
     */
    public function all(): array
    {
        $timeouts = [];

        foreach ($this->jobs as $class) {
            $defaults = (new ReflectionClass($class))->getDefaultProperties();
            $timeout = $defaults['timeout'] ?? null;
            $timeouts[$class] = is_int($timeout) && $timeout > 0 ? $timeout : $this->workerTimeout;
        }

        ksort($timeouts);

        return $timeouts;
    }

    public function longest(): int
    {
        return max([$this->workerTimeout, ...array_values($this->all())]);
    }
}
