<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

enum NavEnvironment: string
{
    case Sandbox = 'sandbox';
    case Production = 'production';
}
