<?php

declare(strict_types=1);

namespace App\Storage;

final class MigrationReport
{
    /** @var array<string, int> */
    private array $counts;

    private int $bytes = 0;

    public function __construct()
    {
        $this->counts = array_fill_keys(array_column(MigrationOutcome::cases(), 'value'), 0);
    }

    public function record(MigrationOutcome $outcome, int $bytes): void
    {
        $this->counts[$outcome->value]++;

        if ($outcome === MigrationOutcome::Copied || $outcome === MigrationOutcome::WouldCopy) {
            $this->bytes += $bytes;
        }
    }

    public function count(MigrationOutcome $outcome): int
    {
        return $this->counts[$outcome->value];
    }

    public function bytes(): int
    {
        return $this->bytes;
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    public function clean(): bool
    {
        return $this->count(MigrationOutcome::Conflict) === 0 && $this->count(MigrationOutcome::Failed) === 0;
    }
}
