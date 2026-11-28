<?php

declare(strict_types=1);

namespace App\Database\Backfill;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

abstract class Backfill implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    final public function __construct(
        public readonly int|string|null $tenant = null,
        public readonly int|string|null $after = null,
    ) {}

    abstract protected function table(): string;

    abstract protected function pending(Builder $query): void;

    abstract protected function copy(Builder $batch): int;

    /**
     * @param  iterable<int|string|null>|null  $tenants
     */
    public static function dispatchForTenants(?iterable $tenants = null): int
    {
        $prototype = new static;
        $count = 0;

        foreach ($tenants ?? $prototype->tenants() as $tenant) {
            static::dispatch($tenant);
            $count++;
        }

        return $count;
    }

    public function handle(DatabaseManager $database): void
    {
        $connection = $database->connection($this->connectionName());
        $keys = $this->nextKeys($connection);

        if ($keys === []) {
            $this->completed();

            return;
        }

        $first = $keys[0];
        $last = $keys[array_key_last($keys)];

        $connection->transaction(function () use ($connection, $first, $last): void {
            $batch = $this->scoped($connection)->whereBetween($this->keyColumn(), [$first, $last]);
            $this->pending($batch);
            $this->copy($batch);
        });

        if (count($keys) < $this->batchSize()) {
            $this->completed();

            return;
        }

        $next = new static($this->tenant, $last);
        $next->onConnection($this->connection)->onQueue($this->queue);
        dispatch($next);
    }

    /**
     * @return iterable<int|string|null>
     */
    public function tenants(): iterable
    {
        $column = $this->tenantColumn();

        if ($column === null) {
            return [null];
        }

        /** @var list<int|string> $tenants */
        $tenants = $this->query(DB::connection($this->connectionName()))
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();

        return $tenants;
    }

    protected function batchSize(): int
    {
        return 1000;
    }

    protected function keyColumn(): string
    {
        return 'id';
    }

    protected function tenantColumn(): ?string
    {
        return 'tenant_id';
    }

    protected function connectionName(): ?string
    {
        return null;
    }

    protected function completed(): void {}

    /**
     * @return list<int|string>
     */
    private function nextKeys(Connection $connection): array
    {
        $query = $this->scoped($connection);
        $this->pending($query);

        if ($this->after !== null) {
            $query->where($this->keyColumn(), '>', $this->after);
        }

        /** @var list<int|string> $keys */
        $keys = $query->orderBy($this->keyColumn())->limit($this->batchSize())->pluck($this->keyColumn())->all();

        return $keys;
    }

    private function scoped(Connection $connection): Builder
    {
        $query = $this->query($connection);
        $column = $this->tenantColumn();

        if ($column !== null) {
            $this->tenant === null ? $query->whereNull($column) : $query->where($column, $this->tenant);
        }

        return $query;
    }

    private function query(Connection $connection): Builder
    {
        return $connection->table($this->table());
    }
}
