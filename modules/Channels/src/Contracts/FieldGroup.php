<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum FieldGroup: string
{
    case Stock = 'stock';
    case Price = 'price';
    case Product = 'product';
}
