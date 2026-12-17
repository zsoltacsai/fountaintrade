<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Exports;

final class ExportCounters
{
    public int $done = 0;

    public int $failed = 0;

    public int $position = 0;
}
