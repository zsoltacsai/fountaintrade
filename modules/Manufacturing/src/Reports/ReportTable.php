<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Reports;

final readonly class ReportTable
{
    /**
     * @param  list<string>  $columns
     * @param  list<array<string, int|string|bool|null>>  $rows
     */
    public function __construct(public array $columns, public array $rows, public bool $truncated = false) {}
}
