<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Fixtures;

use App\Database\Backfill\Backfill;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CopyTitleToName extends Backfill
{
    public const string TABLE = 'ft_backfill_probe';

    public static ?int $failOnBatch = null;

    public static int $batches = 0;

    /** @var list<int|string|null> */
    public static array $completed = [];

    public static function reset(): void
    {
        self::$failOnBatch = null;
        self::$batches = 0;
        self::$completed = [];
    }

    protected function table(): string
    {
        return self::TABLE;
    }

    protected function pending(Builder $query): void
    {
        $query->whereNull('name');
    }

    protected function copy(Builder $batch): int
    {
        self::$batches++;

        if (self::$batches === self::$failOnBatch) {
            throw new RuntimeException('simulated failure');
        }

        return $batch->update(['name' => DB::raw('title')]);
    }

    protected function batchSize(): int
    {
        return 2;
    }

    protected function completed(): void
    {
        self::$completed[] = $this->tenant;
    }
}
