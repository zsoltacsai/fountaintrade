<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

enum ModelFinish: string
{
    case Stop = 'stop';
    case ToolCalls = 'tool_calls';
    case Length = 'length';
    case Other = 'other';
}
