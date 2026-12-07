<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

enum PrivateApiMode: string
{
    case Sandbox = 'sandbox';
    case Live = 'live';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $mode): string => $mode->value, self::cases());
    }
}
