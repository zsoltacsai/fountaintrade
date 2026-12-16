<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

interface ChannelOrderReportSource
{
    public const int MAX_ROWS = 1000;

    /**
     * @return list<OrderReportRow>
     *
     * @throws InvalidChannelOperation
     */
    public function approvedBetween(CarbonImmutable $from, CarbonImmutable $to, int $limit = self::MAX_ROWS): array;
}
