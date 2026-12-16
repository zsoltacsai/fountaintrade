<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use RuntimeException;

final class CatalogUnavailable extends RuntimeException
{
    public static function notEntitled(): self
    {
        return new self('catalog_not_entitled');
    }
}
