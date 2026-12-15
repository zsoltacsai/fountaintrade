<?php

declare(strict_types=1);

namespace Tests\Feature\Queue;

use FountainTrade\Channels\Jobs\ProcessLinkWizardPage;
use FountainTrade\Core\Contracts\Queue\TenantFairness;
use ReflectionClass;
use Tests\TestCase;

final class TenantFairnessJobsTest extends TestCase
{
    public function test_every_job_that_uses_the_fairness_middleware_survives_unlimited_releases(): void
    {
        $found = [];

        foreach ((array) config('queues.jobs') as $class) {
            $reflection = new ReflectionClass($class);
            $source = (string) file_get_contents((string) $reflection->getFileName());

            if (! str_contains($source, 'new TenantFairness')) {
                continue;
            }

            $found[] = $class;
            $defaults = $reflection->getDefaultProperties();

            $this->assertSame(0, $defaults['tries'] ?? null, "{$class} must not cap its attempts: each fairness release counts as an attempt.");
            $this->assertGreaterThan(0, $defaults['maxExceptions'] ?? 0, "{$class} must bound real failures with maxExceptions.");
            $this->assertTrue($reflection->hasMethod('retryUntil'), "{$class} must define retryUntil to bound the total retry window.");
        }

        $this->assertContains(ProcessLinkWizardPage::class, $found);
    }

    public function test_the_link_wizard_page_job_keeps_retrying_for_a_bounded_window(): void
    {
        $job = new ProcessLinkWizardPage(1, 1);

        $this->assertSame(0, $job->tries);
        $this->assertSame(3, $job->maxExceptions);
        $this->assertGreaterThan(now()->addHours(5)->getTimestamp(), $job->retryUntil()->getTimestamp());
        $this->assertLessThanOrEqual(now()->addHours(6)->getTimestamp(), $job->retryUntil()->getTimestamp());
        $this->assertTrue(collect($job->middleware())->contains(fn (object $m): bool => $m instanceof TenantFairness));
    }
}
