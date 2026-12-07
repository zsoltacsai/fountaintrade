<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Closure;
use Illuminate\Database\Query\Builder;

final class ChunkedDeleter
{
    private const int CHUNK_SIZE = 1000;

    /**
     * @param  Closure(): Builder  $query
     */
    public function count(Closure $query): int
    {
        return $query()->count();
    }

    /**
     * @param  Closure(): Builder  $query
     */
    public function delete(Closure $query, string $key = 'id'): int
    {
        $deleted = 0;

        while (true) {
            $ids = $query()->orderBy($key)->limit(self::CHUNK_SIZE)->pluck($key)->all();

            if ($ids === []) {
                return $deleted;
            }

            $deleted += $query()->whereIn($key, $ids)->delete();
        }
    }
}
