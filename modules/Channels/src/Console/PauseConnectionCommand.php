<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

final class PauseConnectionCommand extends ChangeConnectionPauseCommand
{
    protected $signature = 'ft:channels:pause {tenant} {connection}';

    protected $description = 'Pause a channel connection (operator action).';

    protected function pausing(): bool
    {
        return true;
    }
}
