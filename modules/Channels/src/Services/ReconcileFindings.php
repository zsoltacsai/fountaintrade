<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final class ReconcileFindings
{
    public int $total = 0;

    public int $items = 0;

    /**
     * @var array<int, true>
     */
    public array $found = [];

    /**
     * @var array<int, true>
     */
    public array $drift = [];

    /**
     * @var array<int, true>
     */
    public array $missing = [];

    /**
     * @var array<int, true>
     */
    public array $restored = [];

    /**
     * @var array<int, string>
     */
    public array $skuChanged = [];

    /**
     * @var array<int, true>
     */
    public array $stockDrift = [];

    /**
     * @var array<int, true>
     */
    public array $priceDrift = [];

    /**
     * @var array<int, true>
     */
    public array $stockMark = [];

    /**
     * @var array<int, true>
     */
    public array $priceMark = [];

    public function driftCount(): int
    {
        return count($this->drift);
    }
}
