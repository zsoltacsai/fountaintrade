<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use FountainTrade\Channels\Contracts\ChannelHealth;
use FountainTrade\Channels\Contracts\ConnectionStatus;

final readonly class ChannelsSection implements PreflightSection
{
    public function __construct(private ChannelHealth $health) {}

    public function name(): string
    {
        return 'channels';
    }

    public function results(): array
    {
        $report = $this->health->report();
        $authFailed = $report->byStatus[ConnectionStatus::AuthFailed->value] ?? 0;

        return [
            CheckResult::ok('channels-connections', $report->total === 0
                ? 'No channel connection exists.'
                : sprintf('%d channel connection(s): %d live, %d in shadow mode.', $report->total, $report->live, $report->shadow)),
            CheckResult::when(
                $authFailed === 0,
                'channels-auth',
                'No channel connection has failed authentication.',
                sprintf('%d channel connection(s) failed authentication: the tenant must pair them again.', $authFailed),
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $report->degradedTooLong === 0,
                'channels-degraded',
                sprintf('No channel connection has been degraded for more than %d hour(s).', $report->degradedAfterHours),
                sprintf('%d channel connection(s) have been degraded for more than %d hour(s).', $report->degradedTooLong, $report->degradedAfterHours),
                CheckStatus::Warn,
            ),
        ];
    }
}
