<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

use Illuminate\Support\Facades\Lang;

final class IssueMessages
{
    public static function message(string $code, string $module, ?string $locale = null): string
    {
        foreach (['import::issues.'.$code, $module.'::import.issues.'.$code] as $key) {
            if (Lang::has($key, $locale)) {
                return (string) __($key, [], $locale);
            }
        }

        return $code;
    }
}
