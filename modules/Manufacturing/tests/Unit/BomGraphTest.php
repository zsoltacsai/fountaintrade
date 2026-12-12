<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Unit;

use FountainTrade\Manufacturing\Support\BomGraph;
use PHPUnit\Framework\TestCase;

final class BomGraphTest extends TestCase
{
    public function test_a_direct_and_an_indirect_cycle_are_detected(): void
    {
        $this->assertTrue(BomGraph::createsCycle([], 1, [1]));
        $this->assertTrue(BomGraph::createsCycle([2 => [3], 3 => [1]], 1, [2]));
        $this->assertFalse(BomGraph::createsCycle([2 => [3]], 1, [2, 4]));
        $this->assertFalse(BomGraph::createsCycle([2 => [4], 3 => [4]], 1, [2, 3]));
    }

    public function test_the_depth_counts_the_longest_chain_of_levels(): void
    {
        $this->assertSame(0, BomGraph::depth([]));
        $this->assertSame(1, BomGraph::depth([1 => [2, 3]]));
        $this->assertSame(3, BomGraph::depth([1 => [2], 2 => [3], 3 => [4]]));
        $this->assertSame(2, BomGraph::depth([1 => [2, 3], 3 => [4]]));
    }
}
