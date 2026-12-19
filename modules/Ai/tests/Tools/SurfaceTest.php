<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tools\Surface;
use FountainTrade\Ai\Tools\ToolRisk;
use PHPUnit\Framework\TestCase;

final class SurfaceTest extends TestCase
{
    public function test_the_read_class_runs_on_every_surface(): void
    {
        $this->assertTrue(Surface::Assistant->allows(ToolRisk::Read));
        $this->assertTrue(Surface::Mcp->allows(ToolRisk::Read));
    }

    public function test_personal_data_and_writes_stay_off_the_external_surface(): void
    {
        $this->assertTrue(Surface::Assistant->allows(ToolRisk::ReadPersonal));
        $this->assertTrue(Surface::Assistant->allows(ToolRisk::Write));
        $this->assertFalse(Surface::Mcp->allows(ToolRisk::ReadPersonal));
        $this->assertFalse(Surface::Mcp->allows(ToolRisk::Write));
    }
}
