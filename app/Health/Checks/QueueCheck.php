<?php

declare(strict_types=1);

namespace App\Health\Checks;

use App\Health\HealthCheck;
use Illuminate\Queue\QueueManager;

final readonly class QueueCheck implements HealthCheck
{
    public function __construct(private QueueManager $queue) {}

    public function name(): string
    {
        return 'queue';
    }

    public function check(): bool
    {
        return $this->queue->connection()->size() >= 0;
    }
}
