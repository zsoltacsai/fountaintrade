<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

enum DataCategory: string
{
    case Catalog = 'catalog';
    case Stock = 'stock';
    case Sales = 'sales';
    case Orders = 'orders';
    case Customers = 'customers';
    case Finance = 'finance';
}
