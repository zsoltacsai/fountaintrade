<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

enum Surface: string
{
    case Mcp = 'mcp';
    case Assistant = 'assistant';

    public function allows(ToolRisk $risk): bool
    {
        return match ($risk) {
            ToolRisk::Read => true,
            ToolRisk::ReadPersonal, ToolRisk::Write => $this === self::Assistant,
        };
    }
}
