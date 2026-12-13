<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

interface OutboundTargets
{
    /**
     * @throws InvalidChannelOperation
     */
    public function target(string $url): OutboundTarget;
}
