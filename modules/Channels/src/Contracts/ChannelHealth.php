<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

interface ChannelHealth
{
    public function report(): ChannelHealthReport;
}
