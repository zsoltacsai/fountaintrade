<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

use IntlDateFormatter;

enum IntlDateStyle: string
{
    case Short = 'short';
    case Medium = 'medium';
    case Long = 'long';
    case Full = 'full';
    case None = 'none';

    public function toIntlConstant(): int
    {
        return match ($this) {
            self::Short => IntlDateFormatter::SHORT,
            self::Medium => IntlDateFormatter::MEDIUM,
            self::Long => IntlDateFormatter::LONG,
            self::Full => IntlDateFormatter::FULL,
            self::None => IntlDateFormatter::NONE,
        };
    }
}
