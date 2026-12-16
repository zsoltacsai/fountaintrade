<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

final class ResumeConnectionCommand extends ChangeConnectionPauseCommand
{
    protected $signature = 'ft:channels:resume {tenant} {connection}';

    protected $description = 'Resume a paused channel connection (operator action).';

    protected function pausing(): bool
    {
        return false;
    }
}
