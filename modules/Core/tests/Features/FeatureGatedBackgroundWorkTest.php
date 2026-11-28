<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class FeatureGatedBackgroundWorkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.background');
        FeatureGatedJob::$runs = 0;
    }

    public function test_a_queued_job_does_not_run_while_its_flag_is_off(): void
    {
        $log = Log::spy();

        FeatureGatedJob::dispatch();

        $this->assertSame(0, FeatureGatedJob::$runs);
        $log->shouldHaveReceived('info')->once()->with('feature_flag.job_skipped', ['flag' => 'core.background', 'job' => FeatureGatedJob::class]);
    }

    public function test_a_queued_job_runs_when_its_flag_is_on(): void
    {
        $this->enableFeature('core.background');

        FeatureGatedJob::dispatch();

        $this->assertSame(1, FeatureGatedJob::$runs);
    }

    public function test_a_queued_job_checks_the_context_captured_at_dispatch(): void
    {
        $this->enableFeature('core.background', FeatureScope::tenant('8'));

        FeatureGatedJob::dispatch(new FeatureContext('9'));
        $this->assertSame(0, FeatureGatedJob::$runs);

        FeatureGatedJob::dispatch(new FeatureContext('8'));
        $this->assertSame(1, FeatureGatedJob::$runs);
    }

    public function test_a_scheduled_task_runs_only_when_its_flag_is_on_for_the_platform(): void
    {
        $event = $this->app->make(Schedule::class)->call(fn (): null => null)->whenFeatureActive('core.background');

        $this->assertFalse($event->filtersPass($this->app));

        $this->enableFeature('core.background', FeatureScope::tenant('8'));
        $this->assertFalse($event->filtersPass($this->app));

        $this->enableFeature('core.background');
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_a_scheduled_task_with_an_undefined_flag_never_runs(): void
    {
        $event = $this->app->make(Schedule::class)->call(fn (): null => null)->whenFeatureActive('core.undefined');

        $this->assertFalse($event->filtersPass($this->app));
    }
}
