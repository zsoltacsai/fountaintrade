<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class CandidatePage
{
    /**
     * @param  list<CandidateRow>  $rows
     */
    public function __construct(public array $rows, public int $total, public int $page, public int $perPage) {}
}
