<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

final class BomGraph
{
    public const int MAX_DEPTH = 10;

    /**
     * @param  array<int, list<int>>  $edges  product id => component product ids
     * @param  list<int>  $newComponents
     */
    public static function createsCycle(array $edges, int $product, array $newComponents): bool
    {
        $edges[$product] = array_values(array_unique([...($edges[$product] ?? []), ...$newComponents]));
        $seen = [];
        $stack = $newComponents;

        while ($stack !== []) {
            $current = array_pop($stack);

            if ($current === $product) {
                return true;
            }

            if (isset($seen[$current])) {
                continue;
            }

            $seen[$current] = true;

            foreach ($edges[$current] ?? [] as $next) {
                $stack[] = $next;
            }
        }

        return false;
    }

    /**
     * @param  array<int, list<int>>  $edges
     */
    public static function depth(array $edges): int
    {
        $memo = [];
        $longest = 0;

        foreach (array_keys($edges) as $product) {
            $longest = max($longest, self::levels($product, $edges, $memo));
        }

        return $longest;
    }

    /**
     * @param  array<int, list<int>>  $edges
     * @param  array<int, int>  $memo
     */
    private static function levels(int $product, array $edges, array &$memo): int
    {
        if (isset($memo[$product])) {
            return $memo[$product];
        }

        $memo[$product] = 0;
        $deepest = 0;

        foreach ($edges[$product] ?? [] as $component) {
            $deepest = max($deepest, 1 + self::levels($component, $edges, $memo));
        }

        return $memo[$product] = $deepest;
    }
}
