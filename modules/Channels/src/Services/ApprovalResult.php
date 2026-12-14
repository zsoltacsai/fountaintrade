<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class ApprovalResult
{
    public function __construct(public int $linked, public int $conflicts) {}
}
