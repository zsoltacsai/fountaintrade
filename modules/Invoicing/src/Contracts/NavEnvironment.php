<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum NavEnvironment: string
{
    case Test = 'test';
    case Production = 'production';
}
