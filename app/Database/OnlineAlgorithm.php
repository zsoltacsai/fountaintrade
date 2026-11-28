<?php

declare(strict_types=1);

namespace App\Database;

enum OnlineAlgorithm: string
{
    case Instant = 'instant';
    case Inplace = 'inplace';

    public function clause(): string
    {
        return match ($this) {
            self::Instant => 'algorithm=instant',
            self::Inplace => 'algorithm=inplace, lock=none',
        };
    }
}
