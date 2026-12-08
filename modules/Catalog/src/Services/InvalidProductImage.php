<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use RuntimeException;

final class InvalidProductImage extends RuntimeException
{
    public const string TOO_LARGE = 'too_large';

    public const string UNSUPPORTED = 'unsupported';

    public const string UNREADABLE = 'unreadable';

    public const string STORAGE = 'storage';

    public const array MESSAGE_KEYS = [
        self::TOO_LARGE => 'catalog::products.image.errors.too_large',
        self::UNSUPPORTED => 'catalog::products.image.errors.unsupported',
        self::UNREADABLE => 'catalog::products.image.errors.unreadable',
        self::STORAGE => 'catalog::products.image.errors.storage',
    ];

    private function __construct(public readonly string $reason)
    {
        parent::__construct('The product image was rejected: '.$reason.'.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
