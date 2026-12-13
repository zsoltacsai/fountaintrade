<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Routing;

final readonly class OperationInput
{
    public function __construct(public string $name, public int $plannedMinutes) {}
}
