<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

interface ChannelOrderDirectory
{
    public const int MAX_PER_PAGE = 100;

    /**
     * @throws InvalidChannelOperation
     */
    public function list(?string $status = null, ?string $number = null, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, int $page = 1, int $perPage = 25): OrderPage;

    /**
     * @throws InvalidChannelOperation
     */
    public function find(int $id, ?int $connectionId = null): OrderDetail;
}
