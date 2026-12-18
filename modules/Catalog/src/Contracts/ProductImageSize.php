<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

enum ProductImageSize: string
{
    case Thumb = 'thumb';
    case Medium = 'medium';
    case Original = 'original';
}
