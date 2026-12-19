<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

enum ModelRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case Tool = 'tool';
}
