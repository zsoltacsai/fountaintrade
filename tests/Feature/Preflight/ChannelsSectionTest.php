<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\Sections\ChannelsSection;
use FountainTrade\Channels\Contracts\ChannelHealth;
use FountainTrade\Channels\Contracts\ChannelHealthReport;
use Tests\TestCase;

final class ChannelsSectionTest extends TestCase
{
    public function test_a_platform_without_connections_passes(): void
    {
        $results = $this->results(new ChannelHealthReport(0, [], 0, 0, 0, 24));

        $this->assertSame(CheckStatus::Ok, $results['channels-connections']->status);
        $this->assertSame(CheckStatus::Ok, $results['channels-auth']->status);
        $this->assertSame(CheckStatus::Ok, $results['channels-degraded']->status);
        $this->assertStringContainsString('No channel connection', $results['channels-connections']->message);
    }

    public function test_failed_authentication_and_long_degradation_are_warnings_without_failing_the_check(): void
    {
        $results = $this->results(new ChannelHealthReport(5, ['active' => 2, 'auth_failed' => 2, 'degraded' => 1], 2, 3, 1, 24));

        $this->assertSame(CheckStatus::Ok, $results['channels-connections']->status);
        $this->assertStringContainsString('2 live, 3 in shadow', $results['channels-connections']->message);
        $this->assertSame(CheckStatus::Warn, $results['channels-auth']->status);
        $this->assertStringContainsString('2 channel connection(s) failed authentication', $results['channels-auth']->message);
        $this->assertSame(CheckStatus::Warn, $results['channels-degraded']->status);
        $this->assertStringContainsString('more than 24 hour(s)', $results['channels-degraded']->message);
    }

    /**
     * @return array<string, CheckResult>
     */
    private function results(ChannelHealthReport $report): array
    {
        $this->app->instance(ChannelHealth::class, new class($report) implements ChannelHealth
        {
            public function __construct(private readonly ChannelHealthReport $report) {}

            public function report(): ChannelHealthReport
            {
                return $this->report;
            }
        });

        $results = [];

        foreach ($this->app->make(ChannelsSection::class)->results() as $result) {
            $results[$result->id] = $result;
        }

        return $results;
    }
}
