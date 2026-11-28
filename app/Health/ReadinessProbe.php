<?php

declare(strict_types=1);

namespace App\Health;

use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ReadinessProbe
{
    /**
     * @param  list<HealthCheck>  $checks
     */
    public function __construct(private array $checks) {}

    /**
     * @return array<string, bool>
     */
    public function run(): array
    {
        $results = [];

        foreach ($this->checks as $check) {
            $results[$check->name()] = $this->passes($check);
        }

        return $results;
    }

    private function passes(HealthCheck $check): bool
    {
        try {
            $passed = $check->check();
        } catch (Throwable $exception) {
            Log::warning('Readiness check failed.', ['check' => $check->name(), 'exception_class' => $exception::class]);

            return false;
        }

        if (! $passed) {
            Log::warning('Readiness check failed.', ['check' => $check->name()]);
        }

        return $passed;
    }
}
