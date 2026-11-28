<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

use InvalidArgumentException;

final class UnsupportedLocale extends InvalidArgumentException
{
    public static function code(string $locale): self
    {
        return new self(sprintf('Locale [%s] is not supported.', $locale));
    }
}
